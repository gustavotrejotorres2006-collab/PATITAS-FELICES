<?php

/**
 * Kardex por producto (P-14).
 *
 * - Movimientos del producto en orden cronológico con lote y usuario.
 * - Filtro por rango semiabierto [desde 00:00, hasta + 1 día) y validación.
 * - Paginación de 25 movimientos conservando el filtro.
 * - Existencia actual y saldo inicial del periodo.
 * - Índice `(producto_id, created_at)` y su reversión en MariaDB.
 */

use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

afterEach(function (): void {
    DB::purge('mariadb_simulada_kardex');
});

/**
 * Registra un movimiento del producto en la fecha y hora indicadas.
 */
function kardexMovimiento(Producto $producto, string $fecha, string $tipo, float $cantidad, ?LoteInventario $lote = null, ?User $usuario = null, string $motivo = 'Movimiento'): MovimientoInventario
{
    $movimiento = new MovimientoInventario([
        'producto_id' => $producto->id,
        'lote_id' => $lote?->id,
        'tipo' => $tipo,
        'cantidad' => $cantidad,
        'costo_unitario' => 1,
        'motivo' => $motivo,
        'usuario_id' => $usuario?->id,
    ]);
    $movimiento->created_at = CarbonImmutable::parse($fecha);
    $movimiento->updated_at = CarbonImmutable::parse($fecha);
    $movimiento->save();

    return $movimiento;
}

it('muestra los movimientos del producto con lote, usuario, existencia y sin movimientos ajenos', function (): void {
    $administrador = UserFactory::new()->administrador()->create(['name' => 'Ana Administradora']);
    $producto = ProductoFactory::new()->create(['unidad_base' => 'pieza']);
    $lote = LoteInventarioFactory::new()->cantidad(7)->create(['producto_id' => $producto->id, 'numero_lote' => 'LOTE-KX-1']);
    kardexMovimiento($producto, '2026-11-01 09:00', 'entrada', 10, $lote, $administrador, 'Recepción de compra');
    kardexMovimiento($producto, '2026-11-02 10:00', 'salida', 3, $lote, null, 'Consumo interno');
    kardexMovimiento(ProductoFactory::new()->create(), '2026-11-01 09:00', 'entrada', 99, null, null, 'Movimiento ajeno');

    $this->actingAs($administrador)
        ->get(route('portal.inventario.productos.kardex', $producto))
        ->assertOk()
        ->assertSeeInOrder(['Existencia actual', '7.000 pieza', 'Saldo inicial del periodo', '0.000 pieza'])
        ->assertSeeInOrder(['01/11/2026 09:00', 'Entrada', '+10.000', 'LOTE-KX-1', 'Recepción de compra', 'Ana Administradora'])
        ->assertSeeInOrder(['02/11/2026 10:00', 'Salida', '3.000', 'Consumo interno', 'Sistema'])
        ->assertDontSee('Movimiento ajeno');
});

it('filtra por un rango semiabierto que incluye todo el día final y calcula el saldo inicial', function (): void {
    $producto = ProductoFactory::new()->create();
    kardexMovimiento($producto, '2026-10-31 23:59:59', 'entrada', 20, motivo: 'Antes del periodo');
    kardexMovimiento($producto, '2026-10-30 12:00', 'salida', 5, motivo: 'Salida previa');
    kardexMovimiento($producto, '2026-11-01 00:00:00', 'entrada', 4, motivo: 'Inicio exacto');
    kardexMovimiento($producto, '2026-11-05 23:59:59', 'salida', 2, motivo: 'Final del día hasta');
    kardexMovimiento($producto, '2026-11-06 00:00:00', 'entrada', 8, motivo: 'Día siguiente');

    $respuesta = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.inventario.productos.kardex', [$producto, 'desde' => '2026-11-01', 'hasta' => '2026-11-05']))
        ->assertOk()
        ->assertSee('Inicio exacto')
        ->assertSee('Final del día hasta')
        ->assertDontSee('Antes del periodo')
        ->assertDontSee('Salida previa')
        ->assertDontSee('Día siguiente')
        ->assertSeeInOrder(['Saldo inicial del periodo', '15.000']);

    expect($respuesta->viewData('saldoInicial'))->toBe(15.0)
        ->and($respuesta->viewData('movimientos')->total())->toBe(2);
});

it('pagina de 25 en 25 conservando el filtro en los enlaces', function (): void {
    $producto = ProductoFactory::new()->create();

    foreach (range(1, 30) as $minuto) {
        kardexMovimiento($producto, sprintf('2026-11-10 08:%02d', $minuto), 'entrada', 1, motivo: "Mov-{$minuto}-fin");
    }

    $administrador = UserFactory::new()->administrador()->create();
    $primera = $this->actingAs($administrador)
        ->get(route('portal.inventario.productos.kardex', [$producto, 'desde' => '2026-11-10']))
        ->assertOk()
        ->assertSee('Mov-25-fin')
        ->assertDontSee('Mov-26-fin');

    expect($primera->viewData('movimientos')->total())->toBe(30)
        ->and($primera->viewData('movimientos')->nextPageUrl())->toContain('desde=2026-11-10');

    $this->actingAs($administrador)
        ->get(route('portal.inventario.productos.kardex', [$producto, 'desde' => '2026-11-10', 'page' => 2]))
        ->assertOk()
        ->assertSee('Mov-26-fin')
        ->assertSee('Mov-30-fin')
        ->assertDontSee('Mov-25-fin');
});

it('valida el formato y el orden de las fechas', function (array $filtro, string $campo): void {
    $producto = ProductoFactory::new()->create();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.inventario.productos.kardex', [$producto, ...$filtro]))
        ->assertSessionHasErrors($campo);
})->with([
    'hasta anterior a desde' => [['desde' => '2026-11-10', 'hasta' => '2026-11-09'], 'hasta'],
    'desde con otro formato' => [['desde' => '10/11/2026'], 'desde'],
    'hasta no es fecha' => [['hasta' => 'ayer'], 'hasta'],
]);

it('crea el índice del kardex sobre producto y fecha', function (): void {
    expect(Schema::hasIndex('movimientos_inventario', ['producto_id', 'created_at']))->toBeTrue()
        ->and(Schema::hasIndex('movimientos_inventario', 'movimientos_inventario_producto_fecha_index'))->toBeTrue();
});

it('respalda en MariaDB la llave del producto antes de soltar el índice del kardex', function (): void {
    config(['database.connections.mariadb_simulada_kardex' => [
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'sin_servidor',
        'username' => 'sin_servidor',
        'password' => '',
        'prefix' => '',
    ]]);
    $migracion = require database_path('migrations/2026_11_28_180151_add_kardex_index_to_movimientos_inventario.php');
    $conexionOriginal = DB::getDefaultConnection();
    DB::setDefaultConnection('mariadb_simulada_kardex');

    try {
        $sentencias = fn (string $metodo): array => collect(
            DB::connection('mariadb_simulada_kardex')->pretend(fn () => $migracion->{$metodo}())
        )->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'alter table'))->values()->all();
        $subida = $sentencias('up');
        $bajada = $sentencias('down');
    } finally {
        DB::setDefaultConnection($conexionOriginal);
    }

    expect($subida)->toBe([
        'alter table `movimientos_inventario` add index `movimientos_inventario_producto_fecha_index`(`producto_id`, `created_at`)',
    ])->and($bajada)->toBe([
        'alter table `movimientos_inventario` add index `movimientos_inventario_producto_id_foreign`(`producto_id`)',
        'alter table `movimientos_inventario` drop index `movimientos_inventario_producto_fecha_index`',
    ]);
});
