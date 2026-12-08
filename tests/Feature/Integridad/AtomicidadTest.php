<?php

/**
 * Atomicidad e integridad del inventario: las operaciones que tocan varias tablas
 * (`completeSurgery`, `recordAppointment`, `receivePurchase`) deben revertirse por
 * completo si falla cualquiera de sus pasos, y el kardex (movimientos) debe cuadrar
 * siempre con las existencias de los lotes.
 */

use App\Models\Atencion;
use App\Models\CatalogoVacuna;
use App\Models\Cirugia;
use App\Models\Compra;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Services\ClinicaService;
use App\Services\HospitalizacionService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Programa una cirugía el 3 de diciembre a las 10:00 y avanza el reloj hasta después de su hora.
 */
function atomicidadCirugiaLista(): Cirugia
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    $cirugia = app(HospitalizacionService::class)->scheduleSurgery([
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'programada_at' => '2026-12-03T10:00',
        'duracion_minutos' => 60,
    ], $atencion->profesional->user);

    test()->travelTo(CarbonImmutable::parse('2026-12-03 11:30:00'));

    return $cirugia;
}

/**
 * Devuelve Σ entradas − Σ salidas del kardex del producto.
 */
function atomicidadSaldoKardex(Producto $producto): float
{
    $entradas = (float) MovimientoInventario::query()->where('producto_id', $producto->id)->where('tipo', 'entrada')->sum('cantidad');
    $salidas = (float) MovimientoInventario::query()->where('producto_id', $producto->id)->where('tipo', 'salida')->sum('cantidad');

    return round($entradas - $salidas, 3);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

describe('completeSurgery', function (): void {
    it('revierte todo si el segundo insumo no tiene existencias', function (): void {
        $cirugia = atomicidadCirugiaLista();
        $conStock = ProductoFactory::new()->conStock(10)->create();
        $sinStock = ProductoFactory::new()->create();

        expect(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, [
            ['producto_id' => $conStock->id, 'cantidad' => 3],
            ['producto_id' => $sinStock->id, 'cantidad' => 1],
        ], $cirugia->atencion->profesional->user))
            ->toThrow(ValidationException::class, 'No hay existencias suficientes disponibles para completar la salida.');

        expect((float) $conStock->lotes()->first()->cantidad_disponible)->toBe(10.0)
            ->and($conStock->lotes()->first()->estado)->toBe('disponible')
            ->and($cirugia->fresh()->estado)->toBe('programada')
            ->and($cirugia->fresh()->completada_at)->toBeNull()
            ->and($cirugia->espacio->fresh()->estado)->toBe('disponible');
        $this->assertDatabaseCount('cirugia_insumos', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    });

    it('registra un insumo por cada lote consumido con su movimiento', function (): void {
        $cirugia = atomicidadCirugiaLista();
        $producto = ProductoFactory::new()->conStock(2)->create();
        app(InventarioService::class)->createLote([
            'producto_id' => $producto->id,
            'cantidad_inicial' => 5,
            'fecha_caducidad' => '2027-12-31',
        ]);

        app(HospitalizacionService::class)->completeSurgery($cirugia, [
            ['producto_id' => $producto->id, 'cantidad' => 3],
        ], $cirugia->atencion->profesional->user);

        $insumos = $cirugia->insumos()->orderBy('id')->get();

        expect($insumos)->toHaveCount(2)
            ->and($insumos->map(fn ($insumo): float => (float) $insumo->cantidad)->all())->toBe([2.0, 1.0])
            ->and($insumos->every(fn ($insumo): bool => $insumo->movimiento_id !== null))->toBeTrue();
    });
});

describe('recordAppointment', function (): void {
    it('revierte la atención y la primera vacuna si la segunda no tiene existencias', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));
        $cita = CitaFactory::new()->enCurso()->create();
        $vacunaConStock = ProductoFactory::new()->vacuna()->conStock(5)->create();
        $vacunaSinStock = ProductoFactory::new()->vacuna()->create();
        $vacunas = CatalogoVacuna::query()
            ->whereIn('producto_id', [$vacunaConStock->id, $vacunaSinStock->id])
            ->orderBy('id')
            ->get();

        expect(fn () => app(ClinicaService::class)->recordAppointment(
            $cita,
            $cita->profesional,
            $cita->profesional->user,
            [
                'fecha_atencion' => '2026-12-02T10:15',
                'diagnostico' => 'Sano',
                'nota' => 'Aplicación de vacunas.',
                'vacunas_aplicadas' => $vacunas->pluck('id')->all(),
            ],
            $vacunas,
            app(InventarioService::class),
        ))->toThrow(ValidationException::class, 'No hay existencias suficientes disponibles para completar la salida.');

        expect((float) $vacunaConStock->lotes()->first()->cantidad_disponible)->toBe(5.0)
            ->and($cita->fresh()->estado)->toBe('pendiente');
        $this->assertDatabaseCount('atenciones', 0);
        $this->assertDatabaseCount('notas_clinicas', 0);
        $this->assertDatabaseCount('atencion_diagnosticos', 0);
        $this->assertDatabaseCount('vacunaciones', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    });

    it('descuenta una dosis por vacuna y registra la vacunación con su lote', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));
        $cita = CitaFactory::new()->enCurso()->create();
        $producto = ProductoFactory::new()->vacuna()->conStock(5)->create();
        $vacunas = CatalogoVacuna::query()->where('producto_id', $producto->id)->get();

        $atencion = app(ClinicaService::class)->recordAppointment(
            $cita,
            $cita->profesional,
            $cita->profesional->user,
            [
                'fecha_atencion' => '2026-12-02T10:15',
                'diagnostico' => 'Sano',
                'nota' => 'Aplicación de vacuna.',
                'vacunas_aplicadas' => $vacunas->pluck('id')->all(),
            ],
            $vacunas,
            app(InventarioService::class),
        );

        expect((float) $producto->lotes()->first()->cantidad_disponible)->toBe(4.0);
        $this->assertDatabaseHas('vacunaciones', [
            'atencion_id' => $atencion->id,
            'mascota_id' => $cita->mascota_id,
            'vacuna_id' => $vacunas->first()->id,
            'lote' => $producto->lotes()->first()->numero_lote,
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'producto_id' => $producto->id,
            'tipo' => 'salida',
            'referencia_tipo' => Atencion::class,
            'referencia_id' => $atencion->id,
        ]);
    });
});

describe('receivePurchase', function (): void {
    it('calcula el total como suma de líneas redondeadas y crea un lote y una entrada por detalle', function (): void {
        $usuario = UserFactory::new()->administrador()->create();
        $productoA = ProductoFactory::new()->create();
        $productoB = ProductoFactory::new()->create();

        $compra = app(InventarioService::class)->receivePurchase(['fecha' => '2026-12-01'], [
            ['producto_id' => $productoA->id, 'cantidad' => 3, 'costo_unitario' => 1.5],
            ['producto_id' => $productoB->id, 'cantidad' => 2.5, 'costo_unitario' => 4.33333],
        ], $usuario);

        expect($compra->folio)->toMatch('/^COMP-[0-9A-Z]{26}$/')
            ->and($compra->estado)->toBe('recibida')
            ->and((float) $compra->fresh()->total)->toBe(15.33)
            ->and((float) $compra->fresh()->subtotal)->toBe(15.33)
            ->and($compra->detalles)->toHaveCount(2);

        foreach ($compra->detalles as $detalle) {
            $lote = LoteInventario::query()->where('compra_detalle_id', $detalle->id)->sole();

            expect((float) $lote->cantidad_inicial)->toBe((float) $detalle->cantidad)
                ->and((float) $lote->cantidad_disponible)->toBe((float) $detalle->cantidad)
                ->and(MovimientoInventario::query()
                    ->where('lote_id', $lote->id)
                    ->where('tipo', 'entrada')
                    ->where('referencia_tipo', Compra::class)
                    ->where('referencia_id', $compra->id)
                    ->count())->toBe(1);
        }

        $this->assertDatabaseHas('compra_detalles', ['producto_id' => $productoB->id, 'costo_unitario' => 4.3333, 'subtotal' => 10.83]);
    });

    it('revierte la compra completa si el segundo detalle no trae caducidad obligatoria', function (): void {
        $usuario = UserFactory::new()->administrador()->create();
        $productoA = ProductoFactory::new()->create();
        $productoB = ProductoFactory::new()->manejaCaducidad()->create();

        try {
            app(InventarioService::class)->receivePurchase(['fecha' => '2026-12-01'], [
                ['producto_id' => $productoA->id, 'cantidad' => 3, 'costo_unitario' => 1.5],
                ['producto_id' => $productoB->id, 'cantidad' => 1, 'costo_unitario' => 2],
            ], $usuario);
            $this->fail('Se esperaba una ValidationException.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe([
                'detalles.1.fecha_caducidad' => ['La fecha de caducidad es obligatoria para este producto.'],
            ]);
        }

        $this->assertDatabaseCount('compras', 0);
        $this->assertDatabaseCount('compra_detalles', 0);
        $this->assertDatabaseCount('lotes_inventario', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    });
});

it('mantiene el kardex igual a las existencias tras compra, lote, consumo y cirugía', function (): void {
    $usuario = UserFactory::new()->administrador()->create();
    $producto = ProductoFactory::new()->create();
    $servicio = app(InventarioService::class);

    $servicio->receivePurchase(['fecha' => '2026-12-01'], [
        ['producto_id' => $producto->id, 'cantidad' => 10, 'costo_unitario' => 2],
    ], $usuario);
    $servicio->createLote(['producto_id' => $producto->id, 'cantidad_inicial' => 5.5]);
    $servicio->consume($producto, 3.25, $usuario, 'Consumo interno');
    $cirugia = atomicidadCirugiaLista();
    app(HospitalizacionService::class)->completeSurgery($cirugia, [
        ['producto_id' => $producto->id, 'cantidad' => 4],
    ], $usuario);

    $existencias = round((float) LoteInventario::query()->where('producto_id', $producto->id)->sum('cantidad_disponible'), 3);

    expect($existencias)->toBe(8.25)
        ->and(atomicidadSaldoKardex($producto))->toBe($existencias);
});

describe('createLote y registerMovement', function (): void {
    it('rechaza un lote nuevo con cantidad inicial no positiva o disponible distinta', function (array $datos): void {
        $producto = ProductoFactory::new()->create();

        expect(fn () => app(InventarioService::class)->createLote(array_merge(['producto_id' => $producto->id], $datos)))
            ->toThrow(ValidationException::class, 'Un lote nuevo debe ingresar con toda su cantidad inicial disponible.');

        $this->assertDatabaseCount('lotes_inventario', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    })->with([
        'inicial cero' => [['cantidad_inicial' => 0]],
        'inicial negativa' => [['cantidad_inicial' => -2]],
        'inicial menor a media milésima' => [['cantidad_inicial' => 0.0004]],
        'disponible menor que inicial' => [['cantidad_inicial' => 5, 'cantidad_disponible' => 4]],
        'disponible mayor que inicial' => [['cantidad_inicial' => 5, 'cantidad_disponible' => 6]],
    ]);

    it('crea el lote con su movimiento de entrada', function (): void {
        $producto = ProductoFactory::new()->create();

        $lote = app(InventarioService::class)->createLote(['producto_id' => $producto->id, 'cantidad_inicial' => 7.1234]);

        expect($lote->cantidad_inicial)->toBe('7.123')
            ->and($lote->movimientos()->sole()->tipo)->toBe('entrada')
            ->and((float) $lote->movimientos()->sole()->cantidad)->toBe(7.123);
    });

    it('rechaza registrar movimientos que no sean entradas', function (?string $tipo): void {
        $producto = ProductoFactory::new()->conStock(10)->create();

        expect(fn () => app(InventarioService::class)->registerMovement([
            'producto_id' => $producto->id,
            'tipo' => $tipo,
            'cantidad' => 2,
        ]))->toThrow(ValidationException::class, 'Las salidas deben procesarse mediante consumo FIFO.');

        $this->assertDatabaseCount('movimientos_inventario', 0);
        expect((float) $producto->lotes()->first()->cantidad_disponible)->toBe(10.0);
    })->with(['salida', 'ajuste', null]);

    it('rechaza una entrada con cantidad no positiva', function (): void {
        $producto = ProductoFactory::new()->create();

        expect(fn () => app(InventarioService::class)->registerMovement([
            'producto_id' => $producto->id,
            'tipo' => 'entrada',
            'cantidad' => 0,
        ]))->toThrow(ValidationException::class, 'La cantidad de entrada debe ser mayor que cero.');

        $this->assertDatabaseCount('lotes_inventario', 0);
    });
});
