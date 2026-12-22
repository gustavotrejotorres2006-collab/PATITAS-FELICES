<?php

/**
 * Ventas desde el portal (Etapa 6, funcionalidad 5).
 *
 * - Rutas `portal.ventas.*`: Administrador y Recepcionista; Veterinario 403.
 * - Importes manipulados (precio, total, subtotal, descuento, precio por
 *   línea) se rechazan: el total lo calcula el servidor.
 * - Sin caja abierta: error de validación sin escribir nada.
 * - La Recepcionista solo ve sus ventas (listado y detalle, 404 en ajenas).
 * - Referencias de un propietario: solo sus citas y atenciones.
 * - Limitador `comercial-escritura` en las escrituras de caja y ventas.
 */

use App\Models\AnticipoCita;
use App\Models\Cita;
use App\Models\Pago;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Services\CajaService;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Database\Factories\AnticipoCitaFactory;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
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
 * Usuario con el rol indicado y su caja abierta.
 */
function ventaGestionCajero(string $rol = 'Recepcionista'): User
{
    $usuario = UserFactory::new()->conRol($rol)->create();
    app(CajaService::class)->abrir($usuario, '100.00');

    return $usuario;
}

/**
 * Datos válidos de una venta de una pieza de un producto de $80 en efectivo.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function ventaGestionDatos(array $cambios = []): array
{
    $producto = ProductoFactory::new()->conStock(10)->create(['precio_venta' => '80.00']);

    return [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '80.00']],
        ...$cambios,
    ];
}

/**
 * Venta registrada con el servicio por el usuario indicado.
 */
function ventaGestionVenta(User $usuario): Venta
{
    return app(VentaService::class)->registrar(ventaGestionDatos(), $usuario);
}

/**
 * Cita confirmada con un servicio de $250 y un anticipo pagado de $150.
 *
 * @return array{cita: Cita, servicio: Servicio, anticipo: AnticipoCita}
 */
function ventaGestionCitaConAnticipo(): array
{
    $cita = CitaFactory::new()->confirmada()->create();
    $servicio = ServicioFactory::new()->create(['precio' => '250.00']);
    $cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);
    $anticipo = AnticipoCitaFactory::new()->create([
        'cita_id' => $cita->id,
        'monto' => '150.00',
        'estado' => 'pagado',
    ]);

    return compact('cita', 'servicio', 'anticipo');
}

it('rechaza al Veterinario en todas las rutas de ventas', function (string $metodo, string $ruta): void {
    $venta = ventaGestionVenta(ventaGestionCajero('Administrador'));
    $url = match ($ruta) {
        'portal.ventas.show' => route($ruta, $venta),
        'portal.ventas.propietarios.referencias' => route($ruta, PropietarioFactory::new()->create()),
        default => route($ruta),
    };

    $this->actingAs(UserFactory::new()->veterinario()->create())
        ->{$metodo}($url, $metodo === 'post' ? ventaGestionDatos() : [])
        ->assertForbidden();

    expect(Venta::query()->count())->toBe(1);
})->with([
    'index' => ['get', 'portal.ventas.index'],
    'create' => ['get', 'portal.ventas.create'],
    'store' => ['post', 'portal.ventas.store'],
    'show' => ['get', 'portal.ventas.show'],
    'referencias' => ['get', 'portal.ventas.propietarios.referencias'],
]);

it('muestra Ventas en el menú del Administrador y la Recepcionista', function (string $rol): void {
    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->view('portal.partials.navigation')
        ->assertSee('href="'.route('portal.ventas.index').'"', false);
})->with(['Administrador', 'Recepcionista']);

describe('registro', function (): void {
    it('muestra el formulario y registra la venta redirigiendo al detalle', function (): void {
        $cajero = ventaGestionCajero();
        $servicio = ServicioFactory::new()->create(['nombre' => 'Baño medicado', 'precio' => '150.00']);

        $this->actingAs($cajero)
            ->get(route('portal.ventas.create'))
            ->assertOk()
            ->assertSee('Baño medicado')
            ->assertSee('Anticipo de cita')
            ->assertSee('data-plantilla="producto"', false)
            ->assertSee(route('portal.citas.propietarios.buscar'), false);

        $respuesta = $this->post(route('portal.ventas.store'), ventaGestionDatos([
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => '1'], ['servicio_id' => '', 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '30.00'], ['metodo' => 'tarjeta', 'monto' => '200.00'], ['metodo' => 'transferencia', 'monto' => '']],
        ]));

        $venta = Venta::query()->sole();
        $respuesta->assertRedirect(route('portal.ventas.show', $venta))->assertSessionHas('success');
        expect($venta->total)->toBe('230.00')
            ->and(Pago::query()->pluck('metodo')->all())->toBe(['efectivo', 'tarjeta']);

        $this->get(route('portal.ventas.show', $venta))
            ->assertOk()
            ->assertSee($venta->folio)
            ->assertSee('Baño medicado')
            ->assertSee('$230.00')
            ->assertSee('Tarjeta');
    });

    it('aplica el anticipo persistido en la venta y no lo suma al efectivo', function (): void {
        $cajero = ventaGestionCajero();
        ['cita' => $cita, 'servicio' => $servicio, 'anticipo' => $anticipo] = ventaGestionCitaConAnticipo();
        $datos = [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [
                ['metodo' => 'anticipo', 'monto' => '1.00'],
                ['metodo' => 'efectivo', 'monto' => '25.00'],
                ['metodo' => 'tarjeta', 'monto' => '25.00'],
                ['metodo' => 'transferencia', 'monto' => '50.00'],
            ],
        ];

        $this->actingAs($cajero)
            ->getJson(route('portal.ventas.propietarios.referencias', $cita->propietario_id))
            ->assertOk()
            ->assertJsonPath('data.citas.0.anticipo', 15000);

        $this->post(route('portal.ventas.store'), $datos)
            ->assertRedirect(route('portal.ventas.show', Venta::query()->sole()));

        $venta = Venta::query()->sole();
        $arqueo = app(CajaService::class)->calcularArqueo($venta->caja);

        expect($venta->total)->toBe('250.00')
            ->and($venta->pagos()->where('metodo', 'anticipo')->sole()->monto)->toBe('150.00')
            ->and($anticipo->fresh()->estado)->toBe('aplicado')
            ->and($anticipo->fresh()->venta_aplicada_id)->toBe($venta->id)
            ->and($arqueo['ventas_efectivo'])->toBe(2500)
            ->and($arqueo['esperado_efectivo'])->toBe(12500)
            ->and($arqueo['ventas_otros'])->toBe(15000);
    });

    it('rechaza aplicar de nuevo el anticipo después de devolver la venta previa', function (): void {
        $cajero = ventaGestionCajero();
        ['cita' => $cita, 'servicio' => $servicio, 'anticipo' => $anticipo] = ventaGestionCitaConAnticipo();
        $datos = [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [
                ['metodo' => 'anticipo', 'monto' => '1.00'],
                ['metodo' => 'efectivo', 'monto' => '100.00'],
            ],
        ];
        $venta = app(VentaService::class)->registrar($datos, $cajero);
        $venta->update(['estado' => VentaService::ESTADO_DEVUELTA]);

        $this->actingAs($cajero)
            ->from(route('portal.ventas.create'))
            ->post(route('portal.ventas.store'), $datos)
            ->assertSessionHasErrors('pagos');

        expect(Venta::query()->count())->toBe(1)
            ->and($anticipo->fresh()->estado)->toBe('aplicado')
            ->and($anticipo->fresh()->venta_aplicada_id)->toBe($venta->id);
    });

    it('avisa en el formulario si el usuario no tiene caja abierta', function (): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.ventas.create'))
            ->assertOk()
            ->assertSee('Abre tu caja para cobrar')
            ->assertDontSee('action="'.route('portal.ventas.store').'"', false);
    });

    it('rechaza la venta sin caja abierta conservando los datos', function (): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->from(route('portal.ventas.create'))
            ->post(route('portal.ventas.store'), ventaGestionDatos(['observaciones' => 'Nota']))
            ->assertRedirect(route('portal.ventas.create'))
            ->assertSessionHasErrors(['caja' => VentaService::MENSAJE_SIN_CAJA])
            ->assertSessionHasInput('observaciones', 'Nota');

        expect(Venta::query()->count())->toBe(0);
    });

    it('rechaza importes enviados desde el formulario', function (array $manipulacion, string $campo): void {
        $datos = ventaGestionDatos();
        $datos = array_replace_recursive($datos, $manipulacion);

        $this->actingAs(ventaGestionCajero())
            ->post(route('portal.ventas.store'), $datos)
            ->assertSessionHasErrors($campo);

        expect(Venta::query()->count())->toBe(0);
    })->with([
        'total' => [['total' => '1.00'], 'total'],
        'subtotal' => [['subtotal' => '1.00'], 'subtotal'],
        'descuento' => [['descuento' => '79.00'], 'descuento'],
        'precio' => [['precio' => '1.00'], 'precio'],
        'precio por línea' => [['productos' => [['precio_unitario' => '1.00']]], 'productos.0'],
    ]);

    it('rechaza datos manipulados de líneas y pagos', function (array $cambios, string $campo): void {
        $this->actingAs(ventaGestionCajero())
            ->post(route('portal.ventas.store'), ventaGestionDatos($cambios))
            ->assertSessionHasErrors($campo);

        expect(Venta::query()->count())->toBe(0);
    })->with([
        'sin líneas' => [['productos' => []], 'productos'],
        'cantidad negativa' => [['productos' => [['producto_id' => 1, 'cantidad' => '-1']]], 'productos.0.cantidad'],
        'cantidad con cuatro decimales' => [['productos' => [['producto_id' => 1, 'cantidad' => '1.0001']]], 'productos.0.cantidad'],
        'producto repetido' => [['productos' => [['producto_id' => 1, 'cantidad' => '1'], ['producto_id' => 1, 'cantidad' => '1']]], 'productos.0.producto_id'],
        'servicio con cantidad decimal' => [['servicios' => [['servicio_id' => 1, 'cantidad' => '1.5']]], 'servicios.0.cantidad'],
        'sin pagos' => [['pagos' => []], 'pagos'],
        'monto con tres decimales' => [['pagos' => [['metodo' => 'efectivo', 'monto' => '80.001']]], 'pagos.0.monto'],
        'monto texto' => [['pagos' => [['metodo' => 'efectivo', 'monto' => 'ochenta']]], 'pagos.0.monto'],
        'método inválido' => [['pagos' => [['metodo' => 'credito', 'monto' => '80']]], 'pagos.0.metodo'],
        'método repetido' => [['pagos' => [['metodo' => 'efectivo', 'monto' => '40'], ['metodo' => 'efectivo', 'monto' => '40']]], 'pagos.0.metodo'],
        'demasiadas líneas' => [['servicios' => array_map(fn (int $id): array => ['servicio_id' => $id, 'cantidad' => 1], range(1, 50))], 'productos'],
    ]);

    it('rechaza pagos que no cuadran y conserva las filas', function (): void {
        $this->actingAs(ventaGestionCajero())
            ->from(route('portal.ventas.create'))
            ->post(route('portal.ventas.store'), ventaGestionDatos(['pagos' => [['metodo' => 'efectivo', 'monto' => '50.00']]]))
            ->assertRedirect(route('portal.ventas.create'))
            ->assertSessionHasErrors('pagos')
            ->assertSessionHasInput('pagos');

        expect(Venta::query()->count())->toBe(0);
    });
});

describe('visibilidad', function (): void {
    it('la Recepcionista no ve ventas ajenas en el listado ni en el detalle', function (): void {
        $recepcionista = ventaGestionCajero();
        $propia = ventaGestionVenta($recepcionista);
        $ajena = ventaGestionVenta(ventaGestionCajero());

        $this->actingAs($recepcionista)
            ->get(route('portal.ventas.index'))
            ->assertOk()
            ->assertSee($propia->folio)
            ->assertDontSee($ajena->folio);

        $this->get(route('portal.ventas.show', $ajena))->assertNotFound();
        $this->get(route('portal.ventas.show', $propia))->assertOk();
    });

    it('el Administrador ve todas las ventas y filtra por usuario', function (): void {
        $administrador = ventaGestionCajero('Administrador');
        $recepcionista = ventaGestionCajero();
        $ajena = ventaGestionVenta($recepcionista);
        $propia = ventaGestionVenta($administrador);

        $this->actingAs($administrador)
            ->get(route('portal.ventas.index'))
            ->assertSee($ajena->folio)
            ->assertSee($propia->folio);

        $this->get(route('portal.ventas.index', ['usuario_id' => $recepcionista->id]))
            ->assertSee($ajena->folio)
            ->assertDontSee($propia->folio);

        $this->get(route('portal.ventas.show', $ajena))->assertOk();
    });
});

it('devuelve solo las citas cobrables y las atenciones del propietario', function (): void {
    $cita = CitaFactory::new()->confirmada()->create();
    $pendiente = CitaFactory::new()->create(['propietario_id' => $cita->propietario_id, 'mascota_id' => $cita->mascota_id]);
    $cancelada = CitaFactory::new()->cancelada()->create(['propietario_id' => $cita->propietario_id, 'mascota_id' => $cita->mascota_id]);
    $atencion = AtencionFactory::new()->create(['cita_id' => $cita->id]);
    $ajena = CitaFactory::new()->create();

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.ventas.propietarios.referencias', $cita->propietario_id))
        ->assertOk();

    expect(collect($respuesta->json('data.citas'))->pluck('id')->all())->toBe([$cita->id])
        ->and(collect($respuesta->json('data.atenciones'))->pluck('id')->all())->toBe([$atencion->id])
        ->and($respuesta->json('data.citas.0.servicios'))->toBe([])
        ->and([$pendiente->id, $cancelada->id, $ajena->id])->not->toContain($respuesta->json('data.citas.0.id'));

    $this->getJson(route('portal.ventas.propietarios.referencias', PropietarioFactory::new()->inactivo()->create()))
        ->assertNotFound();
});

it('limita las escrituras de caja y ventas con comercial-escritura', function (): void {
    $cajero = UserFactory::new()->recepcionista()->create();
    $this->actingAs($cajero);

    foreach (range(1, 30) as $intento) {
        $this->post(route('portal.ventas.store'), [])->assertSessionHasErrors();
    }

    $this->post(route('portal.caja.abrir'), ['monto_inicial' => '10'])->assertTooManyRequests();
    $this->post(route('portal.ventas.store'), [])->assertTooManyRequests();
});

it('al repoblar tras un error selecciona la cita de la atención elegida', function (): void {
    $atencion = AtencionFactory::new()->create();

    $this->actingAs(ventaGestionCajero())
        ->from(route('portal.ventas.create'))
        ->followingRedirects()
        ->post(route('portal.ventas.store'), ventaGestionDatos([
            'propietario_id' => $atencion->propietario_id,
            'atencion_id' => $atencion->id,
            'pagos' => [['metodo' => 'efectivo', 'monto' => '1.00']],
        ]))
        ->assertOk()
        ->assertSee('<option value="'.$atencion->cita_id.'" data-servicios="[]" data-anticipo="" selected', false)
        ->assertSee('<option value="'.$atencion->id.'" data-cita-id="'.$atencion->cita_id.'" selected', false);

    expect(Venta::query()->count())->toBe(0);
});

it('busca ventas por el producto vendido, sin acentos y sin ampliar el alcance por rol', function (): void {
    $cajera = ventaGestionCajero();
    $vender = fn (User $usuario, string $nombre): Venta => app(VentaService::class)->registrar([
        'productos' => [[
            'producto_id' => ProductoFactory::new()->conStock(10)->create(['nombre' => $nombre, 'precio_venta' => '80.00'])->id,
            'cantidad' => '1',
        ]],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '80.00']],
    ], $usuario);
    $propia = $vender($cajera, 'Analgésico canino');
    $vender($cajera, 'Pelota de goma');
    $vender(ventaGestionCajero('Administrador'), 'Analgésico felino');

    $ventas = $this->actingAs($cajera)
        ->get(route('portal.ventas.index', ['buscar' => 'ANALGESICO']))
        ->assertOk()
        ->viewData('ventas');

    expect($ventas->pluck('id')->all())->toBe([$propia->id]);
});

it('abre la caja desde «Cobrar una venta» y sigue con la venta', function (): void {
    $cajera = UserFactory::new()->recepcionista()->create();

    $this->actingAs($cajera)
        ->get(route('portal.ventas.create'))
        ->assertOk()
        ->assertSee('Abre tu caja para cobrar')
        ->assertSee('name="monto_inicial"', false);

    $this->from(route('portal.ventas.create'))
        ->post(route('portal.caja.abrir'), ['monto_inicial' => '-1', 'destino' => 'venta'])
        ->assertRedirect(route('portal.ventas.create'))
        ->assertSessionHasErrors('monto_inicial');

    $this->post(route('portal.caja.abrir'), ['monto_inicial' => '100', 'destino' => 'https://example.test'])
        ->assertSessionHasErrors('destino');

    expect(app(CajaService::class)->cajaAbiertaDe($cajera))->toBeNull();

    $this->post(route('portal.caja.abrir'), ['monto_inicial' => '100', 'destino' => 'venta'])
        ->assertRedirect(route('portal.ventas.create'));

    $this->get(route('portal.ventas.create'))
        ->assertOk()
        ->assertSee('Nueva venta')
        ->assertDontSee('Abre tu caja para cobrar');
});
