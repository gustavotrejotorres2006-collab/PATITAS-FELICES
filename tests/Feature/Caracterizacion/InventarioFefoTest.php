<?php

/**
 * Caracterización de las salidas de inventario de `InventarioService`:
 *
 * - `consume()` despacha por FEFO: primero la caducidad más próxima, los lotes sin
 *   caducidad al final y, a igual caducidad, el `created_at` y luego el `id` menor.
 * - Excluye lotes vencidos, agotados y productos inactivos; opera con 3 decimales.
 * - `lowStockProducts()` usa `existencias < stock_minimo` y `criticalVaccineProducts()`
 *   usa `existencias <= stock_optimo × 0.15`; ambos ignoran los lotes vencidos.
 */

use App\Models\LoteInventario;
use App\Models\Producto;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Descuenta la cantidad indicada del producto con `InventarioService::consume()`.
 */
function fefoConsumir(Producto $producto, float $cantidad): void
{
    app(InventarioService::class)->consume($producto, $cantidad, null, 'Consumo de prueba');
}

/**
 * Devuelve la cantidad disponible actual del lote como número.
 */
function fefoDisponible(LoteInventario $lote): float
{
    return (float) $lote->fresh()->cantidad_disponible;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

describe('orden FEFO', function (): void {
    it('consume primero la caducidad más próxima y deja al final los lotes sin caducidad', function (): void {
        $producto = ProductoFactory::new()->create();
        $sinCaducidad = LoteInventarioFactory::new()->sinCaducidad()->create(['producto_id' => $producto->id]);
        $a30Dias = LoteInventarioFactory::new()->caducaEn(30)->create(['producto_id' => $producto->id]);
        $a10Dias = LoteInventarioFactory::new()->caducaEn(10)->create(['producto_id' => $producto->id]);
        $a20Dias = LoteInventarioFactory::new()->caducaEn(20)->create(['producto_id' => $producto->id]);

        fefoConsumir($producto, 15);

        expect(fefoDisponible($a10Dias))->toBe(0.0)
            ->and($a10Dias->fresh()->estado)->toBe('agotado')
            ->and(fefoDisponible($a20Dias))->toBe(5.0)
            ->and(fefoDisponible($a30Dias))->toBe(10.0)
            ->and(fefoDisponible($sinCaducidad))->toBe(10.0);

        fefoConsumir($producto, 20);

        expect(fefoDisponible($a20Dias))->toBe(0.0)
            ->and(fefoDisponible($a30Dias))->toBe(0.0)
            ->and(fefoDisponible($sinCaducidad))->toBe(5.0);
    });

    it('desempata la misma caducidad por created_at antes que por id', function (): void {
        $producto = ProductoFactory::new()->create();
        $masNuevo = LoteInventarioFactory::new()->caducaEn(15)->create([
            'producto_id' => $producto->id,
            'created_at' => now(),
        ]);
        $masAntiguo = LoteInventarioFactory::new()->caducaEn(15)->create([
            'producto_id' => $producto->id,
            'created_at' => now()->subDay(),
        ]);

        fefoConsumir($producto, 4);

        expect(fefoDisponible($masAntiguo))->toBe(6.0)
            ->and(fefoDisponible($masNuevo))->toBe(10.0);
    });

    it('desempata la misma caducidad y creación por el id menor', function (): void {
        $producto = ProductoFactory::new()->create();
        $primero = LoteInventarioFactory::new()->caducaEn(15)->create(['producto_id' => $producto->id]);
        $segundo = LoteInventarioFactory::new()->caducaEn(15)->create(['producto_id' => $producto->id]);

        fefoConsumir($producto, 4);

        expect(fefoDisponible($primero))->toBe(6.0)
            ->and(fefoDisponible($segundo))->toBe(10.0);
    });

    it('registra un movimiento de salida por cada lote tocado', function (): void {
        $producto = ProductoFactory::new()->create();
        $primero = LoteInventarioFactory::new()->caducaEn(5)->create(['producto_id' => $producto->id]);
        $segundo = LoteInventarioFactory::new()->caducaEn(9)->create(['producto_id' => $producto->id]);

        $movimientos = app(InventarioService::class)->consume($producto, 12, null, 'Consumo mixto');

        expect($movimientos->pluck('lote_id')->all())->toBe([$primero->id, $segundo->id])
            ->and($movimientos->map(fn ($movimiento): float => (float) $movimiento->cantidad)->all())->toBe([10.0, 2.0])
            ->and($movimientos->pluck('tipo')->unique()->all())->toBe(['salida']);
    });
});

describe('lotes y productos excluidos', function (): void {
    it('consume un lote que caduca hoy', function (): void {
        $producto = ProductoFactory::new()->create();
        $hoy = LoteInventarioFactory::new()->caducaEn(0)->create(['producto_id' => $producto->id]);

        fefoConsumir($producto, 1);

        expect(fefoDisponible($hoy))->toBe(9.0);
    });

    it('ignora los lotes vencidos y agotados al calcular las existencias', function (): void {
        $producto = ProductoFactory::new()->create();
        $vencido = LoteInventarioFactory::new()->vencido()->create(['producto_id' => $producto->id]);
        LoteInventarioFactory::new()->agotado()->create(['producto_id' => $producto->id]);
        $vigente = LoteInventarioFactory::new()->cantidad(2)->create(['producto_id' => $producto->id]);

        expect(fn () => fefoConsumir($producto, 3))
            ->toThrow(ValidationException::class, 'No hay existencias suficientes disponibles para completar la salida.');

        expect(fefoDisponible($vencido))->toBe(10.0)
            ->and(fefoDisponible($vigente))->toBe(2.0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
    });

    it('rechaza el consumo de un producto inactivo', function (): void {
        $producto = ProductoFactory::new()->inactivo()->conStock(10)->create();

        expect(fn () => fefoConsumir($producto, 1))->toThrow(ModelNotFoundException::class);

        expect((float) $producto->lotes()->sum('cantidad_disponible'))->toBe(10.0);
    });
});

describe('precisión de tres decimales', function (): void {
    it('descuenta fracciones de milésima sin error acumulado', function (): void {
        $producto = ProductoFactory::new()->create();
        $lote = LoteInventarioFactory::new()->cantidad(1)->create(['producto_id' => $producto->id]);

        fefoConsumir($producto, 0.333);
        fefoConsumir($producto, 0.333);
        fefoConsumir($producto, 0.333);

        expect($lote->fresh()->cantidad_disponible)->toBe('0.001')
            ->and($lote->fresh()->estado)->toBe('disponible');

        fefoConsumir($producto, 0.001);

        expect($lote->fresh()->cantidad_disponible)->toBe('0.000')
            ->and($lote->fresh()->estado)->toBe('agotado');
    });

    it('rechaza cantidades que redondean a cero milésimas', function (float $cantidad): void {
        $producto = ProductoFactory::new()->conStock(10)->create();

        expect(fn () => fefoConsumir($producto, $cantidad))
            ->toThrow(ValidationException::class, 'La cantidad debe ser mayor que cero.');
    })->with([
        'cero' => [0.0],
        'menos de media milésima' => [0.0004],
        'negativa' => [-1.0],
    ]);
});

describe('alertas de existencias', function (): void {
    it('marca stock bajo solo por debajo del mínimo estricto', function (float $existencias, bool $esBajo): void {
        $producto = ProductoFactory::new()->stockMinimo(5)->create();
        LoteInventarioFactory::new()->cantidad($existencias)->create(['producto_id' => $producto->id]);
        LoteInventarioFactory::new()->vencido()->cantidad(100)->create(['producto_id' => $producto->id]);

        $ids = app(InventarioService::class)->lowStockProducts()->pluck('id');

        expect($ids->contains($producto->id))->toBe($esBajo);
    })->with([
        'una milésima por debajo' => [4.999, true],
        'igual al mínimo' => [5.0, false],
    ]);

    it('marca vacunas críticas en o por debajo del 15 % del stock óptimo', function (float $existencias, bool $esCritica): void {
        $producto = ProductoFactory::new()->vacuna(10)->create();
        LoteInventarioFactory::new()->cantidad($existencias)->create(['producto_id' => $producto->id]);
        LoteInventarioFactory::new()->vencido()->cantidad(100)->create(['producto_id' => $producto->id]);

        $ids = app(InventarioService::class)->criticalVaccineProducts()->pluck('id');

        expect($ids->contains($producto->id))->toBe($esCritica);
    })->with([
        'igual al umbral' => [1.5, true],
        'una milésima por encima' => [1.501, false],
    ]);

    it('calcula el stock actual de la vacuna crítica sin lotes vencidos', function (): void {
        $producto = ProductoFactory::new()->vacuna(10)->create();
        LoteInventarioFactory::new()->cantidad(1)->create(['producto_id' => $producto->id]);
        LoteInventarioFactory::new()->vencido()->cantidad(100)->create(['producto_id' => $producto->id]);

        $critica = app(InventarioService::class)->criticalVaccineProducts()->firstWhere('id', $producto->id);

        expect((float) $critica->stock_actual)->toBe(1.0);
    });

    it('excluye de las vacunas críticas un producto inactivo', function (): void {
        $producto = ProductoFactory::new()->vacuna(10)->inactivo()->create();

        expect(app(InventarioService::class)->criticalVaccineProducts()->pluck('id'))->not->toContain($producto->id);
    });
});
