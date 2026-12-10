<?php

/**
 * Devoluciones de ventas (`DevolucionService`, Etapa 6, funcionalidad 6).
 *
 * - Reingreso a los lotes consumidos o merma por línea; los servicios solo
 *   reembolsan dinero.
 * - Reembolso con el mismo método del pago original y desde la caja abierta
 *   de quien registra; el arqueo resta el efectivo reembolsado.
 * - Devoluciones parciales con importes prorrateados que suman exactamente
 *   el total de la línea; nunca más de lo vendido.
 * - Plazo configurable (`clinica.devoluciones.plazo_dias`).
 * - La Recepcionista necesita la contraseña de un Administrador activo; los
 *   intentos fallidos se auditan y se limitan.
 */

use App\Models\AnticipoCita;
use App\Models\Auditoria;
use App\Models\Devolucion;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Services\AutorizacionAdministradorService;
use App\Services\CajaService;
use App\Services\DevolucionService;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Database\Factories\AnticipoCitaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Usuario con su caja abierta.
 */
function devolucionCajero(string $rol = 'Administrador', string $fondo = '500.00'): User
{
    $usuario = UserFactory::new()->conRol($rol)->create();
    app(CajaService::class)->abrir($usuario, $fondo);

    return $usuario;
}

/**
 * Venta de un producto (3 piezas a 10.01) y un servicio (150.00).
 *
 * @param  list<array{metodo: string, monto: string}>|null  $pagos
 */
function devolucionVenta(User $usuario, ?array $pagos = null): Venta
{
    $producto = ProductoFactory::new()->conStock(10)->create(['precio_venta' => '10.01']);
    $servicio = ServicioFactory::new()->create(['precio' => '150.00']);

    return app(VentaService::class)->registrar([
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '3']],
        'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
        'pagos' => $pagos ?? [['metodo' => 'efectivo', 'monto' => '180.03']],
    ], $usuario);
}

/**
 * Datos de devolución para las líneas indicadas (`[id => [cantidad, destino]]`).
 *
 * @param  array<int, array{0: string, 1?: ?string}>  $lineas
 * @return array{motivo: string, lineas: list<array{venta_detalle_id: int, cantidad: string, destino: ?string}>}
 */
function devolucionDatos(array $lineas): array
{
    return [
        'motivo' => 'El cliente no lo necesitó',
        'lineas' => collect($lineas)->map(fn (array $linea, int $id): array => [
            'venta_detalle_id' => $id,
            'cantidad' => $linea[0],
            'destino' => $linea[1] ?? null,
        ])->values()->all(),
    ];
}

function devolucionRegistrar(Venta $venta, array $lineas, User $usuario, ?User $autorizador = null): Devolucion
{
    return app(DevolucionService::class)->registrar($venta, devolucionDatos($lineas), $usuario, $autorizador ?? $usuario);
}

it('reingresa el producto a su lote, reembolsa en efectivo y marca la venta como devuelta', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    [$producto, $servicio] = $venta->detalles()->orderBy('id')->get()->all();
    $lote = LoteInventario::query()->where('producto_id', $producto->producto_id)->sole();
    $caja = $venta->caja;
    $esperadoAntes = app(CajaService::class)->calcularArqueo($caja)['esperado_efectivo'];

    $devolucion = devolucionRegistrar($venta, [
        $producto->id => ['3', DevolucionService::DESTINO_REINGRESO],
        $servicio->id => ['1'],
    ], $admin);

    expect($devolucion->folio)->toStartWith('DEV-')
        ->and($devolucion->total)->toBe('180.03')
        ->and($devolucion->autorizado_por)->toBe($admin->id)
        ->and($venta->fresh()->estado)->toBe(VentaService::ESTADO_DEVUELTA)
        ->and((float) $lote->fresh()->cantidad_disponible)->toBe(10.0)
        ->and(app(CajaService::class)->calcularArqueo($caja)['esperado_efectivo'])->toBe($esperadoAntes - 18003);

    $reembolso = Reembolso::query()->sole();
    expect($reembolso->metodo)->toBe('efectivo')
        ->and($reembolso->caja_id)->toBe($caja->id)
        ->and($reembolso->monto)->toBe('180.03');

    $entrada = MovimientoInventario::query()->where('tipo', 'entrada')->where('referencia_tipo', Devolucion::class)->sole();
    expect((float) $entrada->cantidad)->toBe(3.0)
        ->and($entrada->lote_id)->toBe($lote->id);

    expect(Auditoria::query()->where('accion', 'venta_devuelta')->sole()->datos_nuevos)
        ->toMatchArray(['folio' => $devolucion->folio, 'total' => '180.03', 'mermas' => 0, 'estado_venta' => 'devuelta']);
});

it('registra la merma sin devolver el producto a las existencias', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $producto = $venta->detalles()->where('tipo', 'producto')->sole();
    $lote = LoteInventario::query()->where('producto_id', $producto->producto_id)->sole();

    devolucionRegistrar($venta, [$producto->id => ['2', DevolucionService::DESTINO_MERMA]], $admin);

    $detalle = Devolucion::query()->sole()->detalles()->sole();
    expect((float) $lote->fresh()->cantidad_disponible)->toBe(7.0)
        ->and($detalle->reingresa_inventario)->toBeFalse()
        ->and($detalle->condicion_producto)->toBe('merma')
        ->and(MovimientoInventario::query()->where('referencia_tipo', Devolucion::class)->exists())->toBeFalse()
        ->and($venta->fresh()->estado)->toBe(VentaService::ESTADO_DEVUELTA_PARCIAL);
});

it('reembolsa un servicio sin movimientos de inventario', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();
    $movimientos = MovimientoInventario::query()->count();

    $devolucion = devolucionRegistrar($venta, [$servicio->id => ['1']], $admin);

    expect($devolucion->total)->toBe('150.00')
        ->and(MovimientoInventario::query()->count())->toBe($movimientos)
        ->and($devolucion->detalles()->sole()->condicion_producto)->toBeNull();
});

it('prorratea las devoluciones parciales y nunca devuelve más de lo vendido', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $producto = $venta->detalles()->where('tipo', 'producto')->sole();

    $primera = devolucionRegistrar($venta, [$producto->id => ['1', DevolucionService::DESTINO_REINGRESO]], $admin);
    $segunda = devolucionRegistrar($venta, [$producto->id => ['2', DevolucionService::DESTINO_REINGRESO]], $admin);

    expect($primera->total)->toBe('10.01')
        ->and($segunda->total)->toBe('20.02');

    expect(fn () => devolucionRegistrar($venta, [$producto->id => ['1', DevolucionService::DESTINO_REINGRESO]], $admin))
        ->toThrow(ValidationException::class, 'solo quedan 0 por devolver');
});

it('reembolsa con el mismo método del pago y reparte entre varios pagos', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin, [
        ['metodo' => 'tarjeta', 'monto' => '100.00'],
        ['metodo' => 'efectivo', 'monto' => '80.03'],
    ]);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();
    $esperadoAntes = app(CajaService::class)->calcularArqueo($venta->caja)['esperado_efectivo'];

    devolucionRegistrar($venta, [$servicio->id => ['1']], $admin);

    expect(Reembolso::query()->orderBy('id')->get(['metodo', 'monto'])->toArray())->toBe([
        ['metodo' => 'tarjeta', 'monto' => '100.00'],
        ['metodo' => 'efectivo', 'monto' => '50.00'],
    ])->and(app(CajaService::class)->calcularArqueo($venta->caja)['esperado_efectivo'])->toBe($esperadoAntes - 5000);
});

it('rechaza la devolución fuera del plazo configurado', function (): void {
    config(['clinica.devoluciones.plazo_dias' => 7]);
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();

    $this->travelTo(CarbonImmutable::parse('2026-12-11 00:00:01'));

    expect(app(DevolucionService::class)->admiteDevolucion($venta))->toBeFalse()
        ->and(fn () => devolucionRegistrar($venta, [$servicio->id => ['1']], $admin))
        ->toThrow(ValidationException::class, 'El plazo de 7 días');
});

it('rechaza devolver ventas en línea y no crea devoluciones ni reembolsos', function (): void {
    $admin = devolucionCajero();
    $cita = CitaFactory::new()->confirmada()->create();
    $anticipo = AnticipoCitaFactory::new()->create([
        'cita_id' => $cita->id,
        'monto' => '100.00',
        'estado' => 'retenido',
    ]);
    $venta = app(VentaService::class)->registrarCargoAnticipo($anticipo, 'pago-mercado-pago-123');
    $linea = $venta->detalles()->sole();

    expect(app(DevolucionService::class)->admiteDevolucion($venta))->toBeFalse()
        ->and(fn () => devolucionRegistrar($venta, [$linea->id => ['1']], $admin))
        ->toThrow(ValidationException::class, 'No se admiten devoluciones de ventas en línea');

    expect(Devolucion::query()->exists())->toBeFalse()
        ->and(Reembolso::query()->exists())->toBeFalse()
        ->and($venta->fresh()->estado)->toBe(VentaService::ESTADO_PAGADA);
});

/**
 * Venta de una cita (servicio de 150.00) y un producto (3 piezas a 10.01),
 * pagada con un anticipo en línea de 100.00 y 80.03 en efectivo.
 *
 * @return array{venta: Venta, anticipo: AnticipoCita}
 */
function devolucionVentaConAnticipo(User $usuario): array
{
    $cita = CitaFactory::new()->confirmada()->create();
    $servicio = ServicioFactory::new()->create(['precio' => '150.00']);
    $cita->servicios()->attach($servicio->id, ['precio' => '150.00', 'duracion_minutos' => 30]);
    $producto = ProductoFactory::new()->conStock(10)->create(['precio_venta' => '10.01']);
    $anticipo = AnticipoCitaFactory::new()->create([
        'cita_id' => $cita->id,
        'monto' => '100.00',
        'estado' => 'pagado',
    ]);
    $venta = app(VentaService::class)->registrar([
        'cita_id' => $cita->id,
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '3']],
        'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
        'pagos' => [
            ['metodo' => 'anticipo', 'monto' => '1.00'],
            ['metodo' => 'efectivo', 'monto' => '80.03'],
        ],
    ], $usuario);

    return ['venta' => $venta, 'anticipo' => $anticipo];
}

describe('venta pagada en parte con anticipo', function (): void {
    it('reembolsa solo lo cobrado en mostrador y deja intacto el anticipo', function (): void {
        $admin = devolucionCajero();
        ['venta' => $venta, 'anticipo' => $anticipo] = devolucionVentaConAnticipo($admin);
        $producto = $venta->detalles()->where('tipo', 'producto')->sole();

        $devolucion = devolucionRegistrar($venta, [$producto->id => ['3', DevolucionService::DESTINO_REINGRESO]], $admin);

        expect($devolucion->total)->toBe('30.03')
            ->and(Reembolso::query()->get(['metodo', 'monto'])->toArray())->toBe([['metodo' => 'efectivo', 'monto' => '30.03']])
            ->and($venta->fresh()->estado)->toBe(VentaService::ESTADO_DEVUELTA_PARCIAL)
            ->and($anticipo->fresh()->only(['estado', 'venta_aplicada_id']))->toBe(['estado' => 'aplicado', 'venta_aplicada_id' => $venta->id]);
    });

    it('rechaza la devolución que excede lo reembolsable en mostrador', function (): void {
        $admin = devolucionCajero();
        ['venta' => $venta, 'anticipo' => $anticipo] = devolucionVentaConAnticipo($admin);
        [$producto, $servicio] = $venta->detalles()->orderBy('id')->get()->all();

        expect(fn () => devolucionRegistrar($venta, [
            $producto->id => ['3', DevolucionService::DESTINO_REINGRESO],
            $servicio->id => ['1'],
        ], $admin))->toThrow(ValidationException::class, 'Solo puedes reembolsar hasta $80.03 y la devolución solicitada es de $180.03.');

        devolucionRegistrar($venta, [$producto->id => ['3', DevolucionService::DESTINO_REINGRESO]], $admin);

        expect(fn () => devolucionRegistrar($venta, [$servicio->id => ['1']], $admin))
            ->toThrow(ValidationException::class, 'Solo puedes reembolsar hasta $50.00 y la devolución solicitada es de $150.00.');

        expect(Devolucion::query()->count())->toBe(1)
            ->and(Reembolso::query()->where('metodo', 'anticipo')->exists())->toBeFalse()
            ->and($venta->fresh()->estado)->toBe(VentaService::ESTADO_DEVUELTA_PARCIAL)
            ->and($anticipo->fresh()->only(['estado', 'venta_aplicada_id']))->toBe(['estado' => 'aplicado', 'venta_aplicada_id' => $venta->id])
            ->and(Auditoria::query()->where('accion', 'anticipo_reembolsado')->exists())->toBeFalse();
    });
});

it('exige caja abierta y efectivo suficiente para el reembolso', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();
    $otro = UserFactory::new()->administrador()->create();

    expect(fn () => devolucionRegistrar($venta, [$servicio->id => ['1']], $otro))
        ->toThrow(ValidationException::class, DevolucionService::MENSAJE_SIN_CAJA);

    app(CajaService::class)->abrir($otro, '10.00');

    expect(fn () => devolucionRegistrar($venta, [$servicio->id => ['1']], $otro))
        ->toThrow(ValidationException::class, 'no tiene efectivo suficiente')
        ->and(Devolucion::query()->exists())->toBeFalse();
});

it('permite a la Recepcionista devolver con la contraseña de un Administrador', function (): void {
    $recepcionista = devolucionCajero('Recepcionista');
    $admin = UserFactory::new()->administrador()->create();
    $venta = devolucionVenta($recepcionista);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();

    $this->actingAs($recepcionista)
        ->get(route('portal.ventas.devoluciones.create', $venta))
        ->assertOk()
        ->assertSee('Autorización del administrador')
        ->assertSee($admin->name);

    $this->actingAs($recepcionista)
        ->post(route('portal.ventas.devoluciones.store', $venta), [
            'motivo' => 'Servicio no realizado',
            'lineas' => [$servicio->id => ['cantidad' => '1']],
            'autorizador_id' => $admin->id,
            'autorizador_password' => 'password',
        ])
        ->assertRedirect(route('portal.ventas.show', $venta))
        ->assertSessionHasNoErrors();

    $devolucion = Devolucion::query()->sole();
    expect($devolucion->usuario_id)->toBe($recepcionista->id)
        ->and($devolucion->autorizado_por)->toBe($admin->id);
});

it('rechaza y audita una autorización inválida sin registrar la devolución', function (callable $autorizador, string $password): void {
    $recepcionista = devolucionCajero('Recepcionista');
    $venta = devolucionVenta($recepcionista);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();

    $this->actingAs($recepcionista)
        ->from(route('portal.ventas.devoluciones.create', $venta))
        ->post(route('portal.ventas.devoluciones.store', $venta), [
            'motivo' => 'Servicio no realizado',
            'lineas' => [$servicio->id => ['cantidad' => '1']],
            'autorizador_id' => $autorizador()->id,
            'autorizador_password' => $password,
        ])
        ->assertSessionHasErrors(['autorizador_password' => AutorizacionAdministradorService::MENSAJE_RECHAZO])
        ->assertSessionMissing('_old_input.autorizador_password');

    expect(Devolucion::query()->exists())->toBeFalse()
        ->and(Auditoria::query()->where('accion', 'autorizacion_rechazada')->count())->toBe(1);
})->with([
    'contraseña incorrecta' => [fn () => UserFactory::new()->administrador()->create(), 'otra-clave'],
    'administrador inactivo' => [fn () => UserFactory::new()->administrador()->inactivo()->create(), 'password'],
    'otra recepcionista' => [fn () => UserFactory::new()->recepcionista()->create(), 'password'],
]);

it('bloquea la autorización tras varios intentos fallidos', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $admin = UserFactory::new()->administrador()->create();
    $servicio = app(AutorizacionAdministradorService::class);

    foreach (range(1, AutorizacionAdministradorService::INTENTOS_MAXIMOS) as $intento) {
        try {
            $servicio->autorizar($recepcionista, $admin->id, 'mala', 'prueba');
        } catch (ValidationException) {
        }
    }

    expect(fn () => $servicio->autorizar($recepcionista, $admin->id, 'password', 'prueba'))
        ->toThrow(ValidationException::class, 'Demasiados intentos');

    RateLimiter::clear('autorizacion-administrador|'.$recepcionista->id);
});

it('no muestra ni devuelve ventas ajenas a la Recepcionista y rechaza al Veterinario', function (): void {
    $venta = devolucionVenta(devolucionCajero());
    $recepcionista = devolucionCajero('Recepcionista');

    $this->actingAs($recepcionista)->get(route('portal.ventas.devoluciones.create', $venta))->assertNotFound();
    $this->actingAs($recepcionista)->post(route('portal.ventas.devoluciones.store', $venta), ['motivo' => 'x', 'lineas' => []])->assertNotFound();

    $veterinario = UserFactory::new()->veterinario()->create();
    $this->actingAs($veterinario)->get(route('portal.ventas.devoluciones.create', $venta))->assertForbidden();
});

it('rechaza importes enviados por el cliente', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $servicio = $venta->detalles()->where('tipo', 'servicio')->sole();

    $this->actingAs($admin)
        ->post(route('portal.ventas.devoluciones.store', $venta), [
            'motivo' => 'Prueba',
            'total' => '1.00',
            'lineas' => [$servicio->id => ['cantidad' => '1', 'monto' => '1.00']],
        ])
        ->assertSessionHasErrors(['total', 'lineas.'.$servicio->id]);

    expect(Devolucion::query()->exists())->toBeFalse();
});

it('muestra la devolución en el detalle de la venta', function (): void {
    $admin = devolucionCajero();
    $venta = devolucionVenta($admin);
    $producto = $venta->detalles()->where('tipo', 'producto')->sole();
    $devolucion = devolucionRegistrar($venta, [$producto->id => ['1', DevolucionService::DESTINO_MERMA]], $admin);

    $this->actingAs($admin)
        ->get(route('portal.ventas.show', $venta))
        ->assertOk()
        ->assertSee($devolucion->folio)
        ->assertSee('merma')
        ->assertSee('con devolución parcial')
        ->assertSee(route('portal.ventas.devoluciones.create', $venta));
});
