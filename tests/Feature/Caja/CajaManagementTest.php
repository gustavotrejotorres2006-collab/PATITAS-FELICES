<?php

/**
 * Caja desde el portal (Etapa 6, funcionalidad 4).
 *
 * - Rutas `portal.caja.*` y `portal.cajas.*`: Administrador y Recepcionista;
 *   el Veterinario recibe 403 en todas.
 * - «Mi caja»: abrir turno, registrar ingresos (y retiros solo el
 *   Administrador: la Recepcionista recibe 403 antes de validar), cierre con
 *   arqueo.
 * - Una caja ajena responde 404 a la Recepcionista (ver, movimientos, cierre),
 *   incluso con datos inválidos; el Administrador ve y opera todas.
 * - Montos manipulados (negativos, tres decimales, texto, excesivos) se
 *   rechazan sin escribir nada.
 */

use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\Pago;
use App\Models\User;
use App\Models\Venta;
use App\Services\CajaService;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Abre la caja del usuario con el servicio.
 */
function cajaGestionAbierta(User $usuario, string $monto = '100.00'): Caja
{
    return app(CajaService::class)->abrir($usuario, $monto);
}

it('rechaza al Veterinario en todas las rutas de caja', function (string $metodo, string $ruta): void {
    $caja = cajaGestionAbierta(UserFactory::new()->administrador()->create());
    $url = str_contains($ruta, 'index') || $ruta === 'portal.caja.abrir' ? route($ruta) : route($ruta, $caja);

    $this->actingAs(UserFactory::new()->veterinario()->create())
        ->{$metodo}($url, ['monto_inicial' => '10', 'tipo' => 'ingreso', 'monto' => '10', 'concepto' => 'X', 'monto_contado' => '10'])
        ->assertForbidden();

    expect(Caja::query()->count())->toBe(1)
        ->and(MovimientoCaja::query()->count())->toBe(0)
        ->and($caja->fresh()->estado)->toBe('abierta');
})->with([
    'mi caja' => ['get', 'portal.caja.index'],
    'abrir' => ['post', 'portal.caja.abrir'],
    'movimientos' => ['post', 'portal.caja.movimientos.store'],
    'formulario de cierre' => ['get', 'portal.caja.cierre'],
    'cerrar' => ['post', 'portal.caja.cerrar'],
    'historial' => ['get', 'portal.cajas.index'],
    'detalle' => ['get', 'portal.cajas.show'],
]);

it('muestra Caja en el menú del Administrador y la Recepcionista, pero no del Veterinario', function (string $rol, bool $visible): void {
    $vista = $this->actingAs(UserFactory::new()->conRol($rol)->create())->view('portal.partials.navigation');

    $visible
        ? $vista->assertSee('href="'.route('portal.caja.index').'"', false)
        : $vista->assertDontSee('href="'.route('portal.caja.index').'"', false);
})->with([
    'Administrador' => ['Administrador', true],
    'Recepcionista' => ['Recepcionista', true],
    'Veterinario' => ['Veterinario', false],
]);

describe('mi caja', function (): void {
    it('muestra el formulario de apertura si no hay turno y abre la caja', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();

        $this->actingAs($recepcionista)
            ->get(route('portal.caja.index'))
            ->assertOk()
            ->assertSee('Abrir turno')
            ->assertSee(route('portal.caja.abrir'), false);

        $this->post(route('portal.caja.abrir'), ['monto_inicial' => '350.75'])
            ->assertRedirect(route('portal.caja.index'))
            ->assertSessionHas('success');

        $caja = Caja::query()->sole();
        expect($caja->usuario_id)->toBe($recepcionista->id)
            ->and($caja->monto_inicial)->toBe('350.75');

        $this->get(route('portal.caja.index'))
            ->assertOk()
            ->assertSee('Turno abierto')
            ->assertSee('$350.75')
            ->assertSee(route('portal.caja.cierre', $caja), false)
            ->assertDontSee('value="retiro"', false);
    });

    it('rechaza una segunda apertura', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        cajaGestionAbierta($recepcionista);

        $this->actingAs($recepcionista)
            ->from(route('portal.caja.index'))
            ->post(route('portal.caja.abrir'), ['monto_inicial' => '10'])
            ->assertRedirect(route('portal.caja.index'))
            ->assertSessionHasErrors(['caja' => CajaService::MENSAJE_CAJA_YA_ABIERTA]);

        expect(Caja::query()->count())->toBe(1);
    });

    it('rechaza fondos iniciales manipulados', function (mixed $monto): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->post(route('portal.caja.abrir'), ['monto_inicial' => $monto])
            ->assertSessionHasErrors('monto_inicial');

        expect(Caja::query()->count())->toBe(0);
    })->with([
        'negativo' => '-5',
        'tres decimales' => '10.005',
        'texto' => 'mil',
        'notación científica' => '1e3',
        'excesivo' => '1000000.00',
        'arreglo' => [['10']],
        'vacío' => '',
    ]);

    it('registra un ingreso de la Recepcionista en su caja', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $caja = cajaGestionAbierta($recepcionista);

        $this->actingAs($recepcionista)
            ->post(route('portal.caja.movimientos.store', $caja), ['tipo' => 'ingreso', 'monto' => '45.50', 'concepto' => 'Cambio'])
            ->assertRedirect(route('portal.caja.index'))
            ->assertSessionHas('success');

        expect(MovimientoCaja::query()->sole())
            ->tipo->toBe('ingreso')
            ->monto->toBe('45.50')
            ->concepto->toBe('Cambio')
            ->usuario_id->toBe($recepcionista->id);

        $this->get(route('portal.caja.index'))->assertSee('Cambio')->assertSee('$145.50');
    });

    it('impide a la Recepcionista registrar retiros con 403', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $caja = cajaGestionAbierta($recepcionista);

        $this->actingAs($recepcionista)
            ->post(route('portal.caja.movimientos.store', $caja), ['tipo' => 'retiro', 'monto' => '10', 'concepto' => 'Retiro'])
            ->assertForbidden();

        expect(MovimientoCaja::query()->count())->toBe(0);
    });

    it('rechaza movimientos con datos manipulados', function (array $datos, string $campo): void {
        $administrador = UserFactory::new()->administrador()->create();
        $caja = cajaGestionAbierta($administrador);

        $this->actingAs($administrador)
            ->post(route('portal.caja.movimientos.store', $caja), [...['tipo' => 'ingreso', 'monto' => '10', 'concepto' => 'Ingreso'], ...$datos])
            ->assertSessionHasErrorsIn('movimiento', $campo);

        expect(MovimientoCaja::query()->count())->toBe(0);
    })->with([
        'monto negativo' => [['monto' => '-10'], 'monto'],
        'monto cero' => [['monto' => '0'], 'monto'],
        'tres decimales' => [['monto' => '1.234'], 'monto'],
        'monto texto' => [['monto' => 'diez'], 'monto'],
        'monto excesivo' => [['monto' => '1000000'], 'monto'],
        'tipo desconocido' => [['tipo' => 'venta'], 'tipo'],
        'sin concepto' => [['concepto' => ''], 'concepto'],
        'concepto largo' => [['concepto' => str_repeat('a', 256)], 'concepto'],
    ]);

    it('rechaza el retiro mayor al efectivo esperado del Administrador', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $caja = cajaGestionAbierta($administrador, '100.00');

        $this->actingAs($administrador)
            ->from(route('portal.caja.index'))
            ->post(route('portal.caja.movimientos.store', $caja), ['tipo' => 'retiro', 'monto' => '100.01', 'concepto' => 'Depósito'])
            ->assertRedirect(route('portal.caja.index'))
            ->assertSessionHasErrorsIn('movimiento', ['monto' => CajaService::MENSAJE_RETIRO_EXCEDE]);

        expect(MovimientoCaja::query()->count())->toBe(0);
    });

    it('no admite movimientos en una caja cerrada', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $caja = cajaGestionAbierta($administrador);
        app(CajaService::class)->cerrar($caja, '100', null, $administrador);

        $this->actingAs($administrador)
            ->post(route('portal.caja.movimientos.store', $caja), ['tipo' => 'ingreso', 'monto' => '10', 'concepto' => 'Tarde'])
            ->assertSessionHasErrorsIn('movimiento', ['caja' => CajaService::MENSAJE_CAJA_CERRADA]);

        expect(MovimientoCaja::query()->count())->toBe(0);
    });
});

describe('cierre', function (): void {
    it('muestra el arqueo y cierra calculando esperado y diferencia con ventas en efectivo y tarjeta', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $caja = cajaGestionAbierta($recepcionista, '200.00');
        $venta = Venta::query()->create([
            'folio' => 'VTA-CIERRE-1',
            'caja_id' => $caja->id,
            'fecha' => now(),
            'subtotal' => '430.00',
            'total' => '430.00',
        ]);
        Pago::query()->create(['venta_id' => $venta->id, 'metodo' => 'efectivo', 'monto' => '130.00']);
        Pago::query()->create(['venta_id' => $venta->id, 'metodo' => 'tarjeta', 'monto' => '300.00']);

        $this->actingAs($recepcionista)
            ->get(route('portal.caja.cierre', $caja))
            ->assertOk()
            ->assertSee('$330.00')
            ->assertSee('$300.00')
            ->assertSee('data-confirmacion', false);

        $this->post(route('portal.caja.cerrar', $caja), ['monto_contado' => '335.00', 'observaciones' => 'Sobrante'])
            ->assertRedirect(route('portal.cajas.show', $caja))
            ->assertSessionHas('success');

        expect($caja->fresh())
            ->estado->toBe('cerrada')
            ->monto_esperado->toBe('330.00')
            ->monto_contado->toBe('335.00')
            ->diferencia->toBe('5.00');

        $this->get(route('portal.cajas.show', $caja))
            ->assertOk()
            ->assertSee('Cerrada')
            ->assertSee('+$5.00 (sobrante)')
            ->assertDontSee(route('portal.caja.movimientos.store', $caja), false);
    });

    it('rechaza efectivos contados manipulados', function (string $monto): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $caja = cajaGestionAbierta($recepcionista);

        $this->actingAs($recepcionista)
            ->post(route('portal.caja.cerrar', $caja), ['monto_contado' => $monto])
            ->assertSessionHasErrors('monto_contado');

        expect($caja->fresh()->estado)->toBe('abierta');
    })->with(['negativo' => '-1', 'tres decimales' => '1.001', 'texto' => 'cien']);

    it('redirige al detalle si la caja ya está cerrada', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $caja = cajaGestionAbierta($administrador);
        app(CajaService::class)->cerrar($caja, '100', null, $administrador);

        $this->actingAs($administrador)
            ->get(route('portal.caja.cierre', $caja))
            ->assertRedirect(route('portal.cajas.show', $caja))
            ->assertSessionHasErrors(['caja' => CajaService::MENSAJE_CAJA_CERRADA]);
    });
});

describe('acceso a cajas ajenas', function (): void {
    it('responde 404 a la Recepcionista en la caja de otro usuario, incluso con datos inválidos', function (string $metodo, string $ruta, array $datos): void {
        $ajena = cajaGestionAbierta(UserFactory::new()->recepcionista()->create());

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->{$metodo}(route($ruta, $ajena), $datos)
            ->assertNotFound();

        expect(MovimientoCaja::query()->count())->toBe(0)
            ->and($ajena->fresh()->estado)->toBe('abierta');
    })->with([
        'detalle' => ['get', 'portal.cajas.show', []],
        'formulario de cierre' => ['get', 'portal.caja.cierre', []],
        'cerrar' => ['post', 'portal.caja.cerrar', ['monto_contado' => '100']],
        'cerrar con datos inválidos' => ['post', 'portal.caja.cerrar', ['monto_contado' => 'x']],
        'ingreso' => ['post', 'portal.caja.movimientos.store', ['tipo' => 'ingreso', 'monto' => '5', 'concepto' => 'X']],
        'ingreso con datos inválidos' => ['post', 'portal.caja.movimientos.store', ['tipo' => 'ingreso', 'monto' => '-5']],
    ]);

    it('permite al Administrador ver, retirar y cerrar la caja de una Recepcionista', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $caja = cajaGestionAbierta(UserFactory::new()->recepcionista()->create(), '300.00');

        $this->actingAs($administrador)
            ->get(route('portal.cajas.show', $caja))
            ->assertOk()
            ->assertSee('value="retiro"', false);

        $this->post(route('portal.caja.movimientos.store', $caja), ['tipo' => 'retiro', 'monto' => '250', 'concepto' => 'Depósito'])
            ->assertRedirect(route('portal.cajas.show', $caja));

        $this->post(route('portal.caja.cerrar', $caja), ['monto_contado' => '50'])
            ->assertRedirect(route('portal.cajas.show', $caja));

        expect($caja->fresh())
            ->estado->toBe('cerrada')
            ->monto_esperado->toBe('50.00')
            ->diferencia->toBe('0.00');
    });
});

describe('historial', function (): void {
    it('muestra al Administrador todas las cajas y filtra por usuario y fecha', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $ana = UserFactory::new()->recepcionista()->create(['name' => 'Ana Caja']);
        $beto = UserFactory::new()->recepcionista()->create(['name' => 'Beto Caja']);
        $cajaAna = cajaGestionAbierta($ana);
        $this->travelTo(CarbonImmutable::parse('2026-12-05 09:00:00'));
        $cajaBeto = cajaGestionAbierta($beto);

        $this->actingAs($administrador)
            ->get(route('portal.cajas.index'))
            ->assertOk()
            ->assertSee(route('portal.cajas.show', $cajaAna), false)
            ->assertSee(route('portal.cajas.show', $cajaBeto), false);

        $this->get(route('portal.cajas.index', ['usuario_id' => $ana->id]))
            ->assertSee(route('portal.cajas.show', $cajaAna), false)
            ->assertDontSee(route('portal.cajas.show', $cajaBeto), false);

        $this->get(route('portal.cajas.index', ['desde' => '2026-12-04', 'hasta' => '2026-12-05']))
            ->assertDontSee(route('portal.cajas.show', $cajaAna), false)
            ->assertSee(route('portal.cajas.show', $cajaBeto), false);

        $this->get(route('portal.cajas.index', ['desde' => '2026-12-05', 'hasta' => '2026-12-01']))
            ->assertSessionHasErrors('hasta');
    });

    it('muestra a la Recepcionista solo sus cajas aunque filtre por otro usuario', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $otra = UserFactory::new()->recepcionista()->create();
        $propia = cajaGestionAbierta($recepcionista);
        $ajena = cajaGestionAbierta($otra);

        $this->actingAs($recepcionista)
            ->get(route('portal.cajas.index', ['usuario_id' => $otra->id]))
            ->assertOk()
            ->assertSee(route('portal.cajas.show', $propia), false)
            ->assertDontSee(route('portal.cajas.show', $ajena), false)
            ->assertDontSee('filtro-usuario', false);
    });
});
