<?php

/**
 * Registro de ventas con `VentaService::registrar()` (Etapa 6, funcionalidad 5).
 *
 * - Precios solo de la base: producto = `precio_venta`; servicio de la cita
 *   cobrada = `cita_servicios.precio`; sin cita = catálogo.
 * - FEFO entre lotes, registrado en `venta_detalle_lotes`.
 * - Atomicidad: falta de stock, pagos que no cuadran o sin caja abierta no
 *   escriben nada (venta, líneas, lotes, movimientos, pagos ni auditoría).
 * - Solo se usa la caja abierta del usuario; el arqueo refleja la venta.
 * - Cita y atención deben ser del propietario y coherentes entre sí.
 * - Concurrencia con estado obsoleto (como `tests/Feature/Concurrencia`): la
 *   caja cerrada o el stock consumido por otra vía se releen en la
 *   transacción. El bloqueo real no es verificable en SQLite en memoria.
 */

use App\Models\AnticipoCita;
use App\Models\Auditoria;
use App\Models\Caja;
use App\Models\Cita;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Pago;
use App\Models\Producto;
use App\Models\Servicio;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaDetalleLote;
use App\Services\CajaService;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Database\Factories\AnticipoCitaFactory;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
});

/**
 * Recepcionista con su caja abierta.
 *
 * @return array{0: User, 1: Caja}
 */
function registroVentaCajero(string $fondo = '100.00'): array
{
    $usuario = UserFactory::new()->recepcionista()->create();

    return [$usuario, app(CajaService::class)->abrir($usuario, $fondo)];
}

/**
 * Producto de venta al público con un lote del stock indicado.
 *
 * @param  array<string, mixed>  $atributos
 */
function registroVentaProducto(float $stock = 10, array $atributos = []): Producto
{
    return ProductoFactory::new()->conStock($stock)->create(['precio_venta' => '80.00', ...$atributos]);
}

/**
 * Registra una venta con el servicio.
 *
 * @param  array<string, mixed>  $datos
 */
function registroVentaRegistrar(User $usuario, array $datos): Venta
{
    return app(VentaService::class)->registrar($datos, $usuario);
}

/**
 * Conteo de las tablas que escribe una venta.
 *
 * @return array<string, int>
 */
function registroVentaConteos(): array
{
    return [
        'ventas' => Venta::query()->count(),
        'detalles' => VentaDetalle::query()->count(),
        'lotes' => VentaDetalleLote::query()->count(),
        'salidas' => MovimientoInventario::query()->where('tipo', 'salida')->count(),
        'pagos' => Pago::query()->count(),
        'auditoria' => Auditoria::query()->where('accion', 'venta_registrada')->count(),
    ];
}

const REGISTRO_VENTA_SIN_ESCRITURAS = ['ventas' => 0, 'detalles' => 0, 'lotes' => 0, 'salidas' => 0, 'pagos' => 0, 'auditoria' => 0];

/**
 * Cita (confirmada, o la indicada) con un servicio de 250.00 y un anticipo
 * de 100.00 en el estado indicado.
 *
 * @return array{0: Cita, 1: Servicio, 2: AnticipoCita}
 */
function registroVentaCitaConAnticipo(string $estado = 'pagado', ?Cita $cita = null): array
{
    $cita ??= CitaFactory::new()->confirmada()->create();
    $servicio = ServicioFactory::new()->create(['precio' => '250.00']);
    $cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);
    $anticipo = AnticipoCitaFactory::new()->create(['cita_id' => $cita->id, 'monto' => '100.00', 'estado' => $estado]);

    return [$cita, $servicio, $anticipo];
}

it('registra productos y servicios con precios de la base, pagos exactos y auditoría sin datos personales', function (): void {
    [$cajero, $caja] = registroVentaCajero();
    $producto = registroVentaProducto(10, ['precio_venta' => '12.35', 'nombre' => 'Croquetas Premium']);
    $servicio = ServicioFactory::new()->create(['precio' => '250.00']);
    $propietario = PropietarioFactory::new()->create(['nombre' => 'Lucía', 'apellido' => 'Privada']);

    $venta = registroVentaRegistrar($cajero, [
        'propietario_id' => $propietario->id,
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '1.5']],
        'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 2]],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '18.53'], ['metodo' => 'tarjeta', 'monto' => '500.00']],
    ]);

    expect($venta->fresh())
        ->folio->toStartWith('VTA-')
        ->caja_id->toBe($caja->id)
        ->usuario_id->toBe($cajero->id)
        ->propietario_id->toBe($propietario->id)
        ->total->toBe('518.53')
        ->subtotal->toBe('518.53')
        ->descuento->toBe('0.00')
        ->estado->toBe('pagada');
    expect($venta->detalles()->orderBy('id')->get(['tipo', 'cantidad', 'precio_unitario', 'total'])->toArray())->toBe([
        ['tipo' => 'producto', 'cantidad' => '1.500', 'precio_unitario' => '12.35', 'total' => '18.53'],
        ['tipo' => 'servicio', 'cantidad' => '2.000', 'precio_unitario' => '250.00', 'total' => '500.00'],
    ]);

    $auditoria = Auditoria::query()->where('accion', 'venta_registrada')->sole();
    expect($auditoria->datos_nuevos)->toBe([
        'folio' => $venta->folio,
        'caja_id' => $caja->id,
        'total' => '518.53',
        'lineas' => 2,
        'metodos' => ['efectivo', 'tarjeta'],
    ])->and(json_encode($auditoria->datos_nuevos))->not->toContain('Lucía')->not->toContain('Croquetas');
});

it('consume primero el lote que caduca antes y registra cada lote consumido', function (): void {
    [$cajero] = registroVentaCajero();
    $producto = ProductoFactory::new()->create(['precio_venta' => '10.00']);
    $tardio = LoteInventarioFactory::new()->cantidad(5)->caducaEn(90)->create(['producto_id' => $producto->id]);
    $proximo = LoteInventarioFactory::new()->cantidad(2)->caducaEn(10)->create(['producto_id' => $producto->id]);

    $venta = registroVentaRegistrar($cajero, [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '3']],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '30']],
    ]);

    $consumos = VentaDetalleLote::query()->orderBy('id')->get(['venta_detalle_id', 'lote_id', 'cantidad']);
    expect($consumos->map(fn (VentaDetalleLote $consumo): array => [$consumo->lote_id, $consumo->cantidad])->all())
        ->toBe([[$proximo->id, '2.000'], [$tardio->id, '1.000']])
        ->and($consumos->pluck('venta_detalle_id')->unique()->all())->toBe([$venta->detalles()->sole()->id])
        ->and(MovimientoInventario::query()->where('referencia_tipo', Venta::class)->where('referencia_id', $venta->id)->count())->toBe(2)
        ->and((float) $proximo->fresh()->cantidad_disponible)->toBe(0.0)
        ->and((float) $tardio->fresh()->cantidad_disponible)->toBe(4.0);
});

it('revierte toda la venta si una línea no tiene existencias suficientes', function (): void {
    [$cajero] = registroVentaCajero();
    $conStock = registroVentaProducto(10);
    $escaso = registroVentaProducto(1);

    expect(fn () => registroVentaRegistrar($cajero, [
        'productos' => [
            ['producto_id' => $conStock->id, 'cantidad' => '2'],
            ['producto_id' => $escaso->id, 'cantidad' => '2'],
        ],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '320']],
    ]))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('productos.1.cantidad');
    });

    expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS)
        ->and((float) $conStock->lotes()->sole()->cantidad_disponible)->toBe(10.0);
});

it('rechaza pagos que no suman exactamente el total', function (array $pagos): void {
    [$cajero] = registroVentaCajero();
    $producto = registroVentaProducto();

    expect(fn () => registroVentaRegistrar($cajero, [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        'pagos' => $pagos,
    ]))->toThrow(ValidationException::class);

    expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
})->with([
    'pago parcial' => [[['metodo' => 'efectivo', 'monto' => '79.99']]],
    'pago de más' => [[['metodo' => 'efectivo', 'monto' => '100.00']]],
    'mixto que no cuadra' => [[['metodo' => 'efectivo', 'monto' => '40'], ['metodo' => 'tarjeta', 'monto' => '30']]],
    'método no admitido' => [[['metodo' => 'credito', 'monto' => '80']]],
]);

it('rechaza la venta sin caja abierta sin escribir nada, aunque otro usuario tenga caja abierta', function (): void {
    $cajero = UserFactory::new()->recepcionista()->create();
    $otraCaja = app(CajaService::class)->abrir(UserFactory::new()->administrador()->create(), '100');
    $producto = registroVentaProducto();

    expect(fn () => registroVentaRegistrar($cajero, [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
    ]))->toThrow(ValidationException::class, VentaService::MENSAJE_SIN_CAJA);

    expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS)
        ->and(app(CajaService::class)->calcularArqueo($otraCaja)['esperado_efectivo'])->toBe(10000);
});

it('rechaza productos inactivos, eliminados o que no se venden al público', function (string $estado): void {
    [$cajero] = registroVentaCajero();
    $producto = match ($estado) {
        'inactivo' => registroVentaProducto(10, ['estado' => 'inactivo']),
        'uso interno' => registroVentaProducto(10, ['venta_publico' => false]),
        'eliminado' => tap(registroVentaProducto())->delete(),
    };

    expect(fn () => registroVentaRegistrar($cajero, [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
    ]))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('productos.0.producto_id');
    });

    expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
})->with(['inactivo', 'uso interno', 'eliminado']);

it('rechaza servicios inactivos que no pertenecen a la cita', function (): void {
    [$cajero] = registroVentaCajero();
    $servicio = ServicioFactory::new()->inactivo()->create();

    expect(fn () => registroVentaRegistrar($cajero, [
        'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '1']],
    ]))->toThrow(function (ValidationException $exception): void {
        expect($exception->errors())->toHaveKey('servicios.0.servicio_id');
    });
});

describe('precio de servicios y referencias', function (): void {
    it('cobra el precio guardado en la cita y, sin cita, el del catálogo', function (): void {
        [$cajero] = registroVentaCajero();
        $servicio = ServicioFactory::new()->create(['precio' => '300.00']);
        $cita = CitaFactory::new()->completada()->create();
        $cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);
        $servicio->update(['precio' => '300.00']);

        $conCita = registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'tarjeta', 'monto' => '250.00']],
        ]);
        $sinCita = registroVentaRegistrar($cajero, [
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'tarjeta', 'monto' => '300.00']],
        ]);

        expect($conCita->fresh())
            ->total->toBe('250.00')
            ->cita_id->toBe($cita->id)
            ->propietario_id->toBe($cita->propietario_id)
            ->and($sinCita->fresh()->total)->toBe('300.00');
    });

    it('usa la cita de la atención para el precio y cobra aunque el servicio se haya desactivado', function (): void {
        [$cajero] = registroVentaCajero();
        $servicio = ServicioFactory::new()->create(['precio' => '300.00']);
        $atencion = AtencionFactory::new()->create();
        $atencion->cita->servicios()->attach($servicio->id, ['precio' => '199.90', 'duracion_minutos' => 30]);
        $servicio->update(['activo' => false]);

        $venta = registroVentaRegistrar($cajero, [
            'atencion_id' => $atencion->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '199.90']],
        ]);

        expect($venta->fresh())
            ->total->toBe('199.90')
            ->atencion_id->toBe($atencion->id)
            ->cita_id->toBe($atencion->cita_id);
    });

    it('rechaza cita o atención de otro propietario y una atención que no es de la cita', function (array $datos, string $campo): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto();
        $cita = CitaFactory::new()->confirmada()->create();
        $otroPropietario = PropietarioFactory::new()->create();
        $atencionAjena = AtencionFactory::new()->create();
        $reemplazos = [
            ':cita' => $cita->id,
            ':otro' => $otroPropietario->id,
            ':atencion' => $atencionAjena->id,
        ];
        $datos = array_map(fn (string $valor): int => $reemplazos[$valor], $datos);

        expect(fn () => registroVentaRegistrar($cajero, [
            ...$datos,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(function (ValidationException $exception) use ($campo): void {
            expect($exception->errors())->toHaveKey($campo);
        });

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    })->with([
        'cita de otro propietario' => [['propietario_id' => ':otro', 'cita_id' => ':cita'], 'cita_id'],
        'atención de otro propietario' => [['propietario_id' => ':otro', 'atencion_id' => ':atencion'], 'atencion_id'],
        'atención de otra cita' => [['cita_id' => ':cita', 'atencion_id' => ':atencion'], 'atencion_id'],
    ]);

    it('rechaza cobrar una cita que no está confirmada ni completada', function (string $estado): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto();

        expect(fn () => registroVentaRegistrar($cajero, [
            'cita_id' => CitaFactory::new()->create(['estado' => $estado])->id,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(ValidationException::class, 'Solo se cobran citas confirmadas o completadas.');

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    })->with(['pendiente', 'cancelada', 'no_asistio']);

    it('rechaza una segunda venta de la misma cita, también a través de su atención', function (): void {
        [$cajero] = registroVentaCajero();
        $servicio = ServicioFactory::new()->create(['precio' => '300.00']);
        $atencion = AtencionFactory::new()->create();
        $atencion->cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);
        $cobro = fn (array $referencia): Venta => registroVentaRegistrar($cajero, [
            ...$referencia,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '250.00']],
        ]);
        $primera = $cobro(['cita_id' => $atencion->cita_id]);

        expect(fn () => $cobro(['cita_id' => $atencion->cita_id]))
            ->toThrow(ValidationException::class, "Esta cita o atención ya se cobró en la venta {$primera->folio}.");
        expect(fn () => $cobro(['atencion_id' => $atencion->id]))
            ->toThrow(ValidationException::class, "Esta cita o atención ya se cobró en la venta {$primera->folio}.");
        expect(Venta::query()->count())->toBe(1);
    });

    it('rechaza una segunda venta de la misma atención sin cita y libera la cita de una venta devuelta', function (): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto();
        $atencion = AtencionFactory::new()->sinCita()->create();
        $cobro = fn (): Venta => registroVentaRegistrar($cajero, [
            'atencion_id' => $atencion->id,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]);
        $primera = $cobro();

        expect(fn () => $cobro())->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toHaveKey('atencion_id');
        });

        Venta::query()->whereKey($primera->id)->update(['estado' => VentaService::ESTADO_DEVUELTA]);

        expect($cobro()->atencion_id)->toBe($atencion->id);
    });

    it('cobra un servicio de la cita una sola vez y con cantidad 1', function (): void {
        [$cajero] = registroVentaCajero();
        $servicio = ServicioFactory::new()->create(['precio' => '300.00']);
        $cita = CitaFactory::new()->confirmada()->create();
        $cita->servicios()->attach($servicio->id, ['precio' => '250.00', 'duracion_minutos' => 30]);

        expect(fn () => registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 2]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '500.00']],
        ]))->toThrow(function (ValidationException $exception): void {
            expect($exception->errors())->toHaveKey('servicios.0.cantidad');
        });

        expect(fn () => registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1], ['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '500.00']],
        ]))->toThrow(ValidationException::class, 'Cada servicio debe aparecer una sola vez.');

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    });

    it('rechaza la venta si el propietario deducido de la cita o la atención está inactivo', function (string $referencia): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto();
        $atencion = AtencionFactory::new()->create();
        $atencion->propietario()->update(['estado' => 'inactivo']);
        $datos = $referencia === 'cita_id' ? ['cita_id' => $atencion->cita_id] : ['atencion_id' => $atencion->id];

        expect(fn () => registroVentaRegistrar($cajero, [
            ...$datos,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(function (ValidationException $exception) use ($referencia): void {
            expect($exception->errors())->toBe([$referencia => ['El propietario no existe o está inactivo.']]);
        });

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    })->with(['cita_id', 'atencion_id']);
});

describe('anticipo de la cita', function (): void {
    it('rechaza cobrar la cita con anticipo pagado sin aplicarlo, también a través de su atención', function (string $referencia): void {
        [$cajero] = registroVentaCajero();
        $atencion = AtencionFactory::new()->create();
        [$cita, $servicio, $anticipo] = registroVentaCitaConAnticipo('pagado', $atencion->cita);
        $referencias = $referencia === 'cita_id' ? ['cita_id' => $cita->id] : ['atencion_id' => $atencion->id];

        expect(fn () => registroVentaRegistrar($cajero, [
            ...$referencias,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '250.00']],
        ]))->toThrow(ValidationException::class, 'La cita tiene un anticipo pagado de $100.00. Agrega el método «Anticipo de cita» a los pagos para aplicarlo.');

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS)
            ->and($anticipo->fresh()->only(['estado', 'venta_aplicada_id']))->toBe(['estado' => 'pagado', 'venta_aplicada_id' => null]);
    })->with(['cita_id', 'atencion_id']);

    it('cobra la cita aplicando el anticipo pagado', function (): void {
        [$cajero] = registroVentaCajero();
        [$cita, $servicio, $anticipo] = registroVentaCitaConAnticipo();

        $venta = registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'anticipo', 'monto' => '1.00'], ['metodo' => 'efectivo', 'monto' => '150.00']],
        ]);

        expect($venta->pagos()->orderBy('id')->get(['metodo', 'monto'])->toArray())->toBe([
            ['metodo' => 'anticipo', 'monto' => '100.00'],
            ['metodo' => 'efectivo', 'monto' => '150.00'],
        ])->and($anticipo->fresh()->only(['estado', 'venta_aplicada_id']))->toBe(['estado' => 'aplicado', 'venta_aplicada_id' => $venta->id]);
    });

    it('cobra la cita sin exigir el anticipo si no está pagado', function (string $estado): void {
        [$cajero] = registroVentaCajero();
        [$cita, $servicio, $anticipo] = registroVentaCitaConAnticipo($estado);

        registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '250.00']],
        ]);

        expect(Venta::query()->count())->toBe(1)
            ->and($anticipo->fresh()->estado)->toBe($estado);
    })->with(['pendiente', 'reembolsado']);

    it('rechaza una venta cuyo total es menor que el anticipo', function (): void {
        [$cajero] = registroVentaCajero();
        [$cita, , $anticipo] = registroVentaCitaConAnticipo();
        $producto = registroVentaProducto(10, ['precio_venta' => '40.00']);

        expect(fn () => registroVentaRegistrar($cajero, [
            'cita_id' => $cita->id,
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'anticipo', 'monto' => '40.00']],
        ]))->toThrow(ValidationException::class, 'El total de la venta ($40.00) es menor que el anticipo pagado de la cita ($100.00). Agrega los servicios o productos cobrados para cubrir el anticipo.');

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS)
            ->and($anticipo->fresh()->estado)->toBe('pagado');
    });
});

it('refleja en el arqueo de la caja la venta en efectivo y separa la tarjeta', function (): void {
    [$cajero, $caja] = registroVentaCajero('100.00');
    $producto = registroVentaProducto();

    registroVentaRegistrar($cajero, [
        'productos' => [['producto_id' => $producto->id, 'cantidad' => '2']],
        'pagos' => [['metodo' => 'efectivo', 'monto' => '60.00'], ['metodo' => 'tarjeta', 'monto' => '100.00']],
    ]);

    $arqueo = app(CajaService::class)->calcularArqueo($caja);
    expect($arqueo['ventas_efectivo'])->toBe(6000)
        ->and($arqueo['ventas_tarjeta'])->toBe(10000)
        ->and($arqueo['esperado_efectivo'])->toBe(16000);
});

describe('estado obsoleto', function (): void {
    it('respeta las reservas vigentes y libera las vencidas para las ventas de mostrador', function (bool $vencida): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto(5);
        $pedido = PedidoFactory::new()->create([
            'reservado_hasta' => $vencida ? now()->subSecond() : now()->addMinutes(10),
        ]);
        $pedido->detalles()->create([
            'producto_id' => $producto->id,
            'cantidad' => '4.000',
            'precio_unitario' => '80.00',
            'total' => '320.00',
        ]);

        if ($vencida) {
            $venta = registroVentaRegistrar($cajero, [
                'productos' => [['producto_id' => $producto->id, 'cantidad' => '2']],
                'pagos' => [['metodo' => 'efectivo', 'monto' => '160']],
            ]);

            expect($venta->total)->toBe('160.00');
        } else {
            expect(fn () => registroVentaRegistrar($cajero, [
                'productos' => [['producto_id' => $producto->id, 'cantidad' => '2']],
                'pagos' => [['metodo' => 'efectivo', 'monto' => '160']],
            ]))->toThrow(ValidationException::class);
        }
    })->with([
        'reserva vigente' => [false],
        'reserva vencida' => [true],
    ]);

    it('rechaza la venta si la caja se cerró por otra vía después de cargar el formulario', function (): void {
        [$cajero, $caja] = registroVentaCajero();
        $producto = registroVentaProducto();
        app(CajaService::class)->cerrar($caja->fresh(), '100', null, $cajero);

        expect(fn () => registroVentaRegistrar($cajero, [
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(ValidationException::class, VentaService::MENSAJE_SIN_CAJA);

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    });

    it('relee el stock y el estado del producto dentro de la transacción', function (): void {
        [$cajero] = registroVentaCajero();
        $producto = registroVentaProducto(3);
        LoteInventario::query()->where('producto_id', $producto->id)->update(['cantidad_disponible' => 0.5]);

        expect(fn () => registroVentaRegistrar($cajero, [
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(ValidationException::class);

        Producto::query()->whereKey($producto->id)->update(['estado' => 'inactivo']);
        LoteInventario::query()->where('producto_id', $producto->id)->update(['cantidad_disponible' => 3]);

        expect(fn () => registroVentaRegistrar($cajero, [
            'productos' => [['producto_id' => $producto->id, 'cantidad' => '1']],
            'pagos' => [['metodo' => 'efectivo', 'monto' => '80']],
        ]))->toThrow(ValidationException::class);

        expect(registroVentaConteos())->toBe(REGISTRO_VENTA_SIN_ESCRITURAS);
    });
});
