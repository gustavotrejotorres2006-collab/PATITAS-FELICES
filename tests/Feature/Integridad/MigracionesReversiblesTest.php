<?php

/**
 * Reversibilidad de las migraciones.
 *
 * Se ejecutan sobre una conexión SQLite en memoria propia (`migraciones_aisladas`),
 * independiente de la conexión de pruebas que prepara `RefreshDatabase`, para poder
 * aplicar y revertir el esquema completo sin afectar a otras pruebas.
 *
 * El orden de las sentencias del `down()` de la vinculación vacuna-producto (P-10)
 * se comprueba además con la gramática de MariaDB en modo `pretend`, que genera el
 * SQL sin conectarse a ningún servidor.
 */

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    config(['database.connections.migraciones_aisladas' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
});

afterEach(function (): void {
    DB::purge('migraciones_aisladas');
    DB::purge('mariadb_simulada');
});

/**
 * Ejecuta el callback con la conexión indicada como conexión por omisión, que es
 * la que usan las migraciones a través de la fachada `Schema`, y la restaura después.
 */
function migracionesConConexion(string $conexion, Closure $callback): mixed
{
    $conexionOriginal = DB::getDefaultConnection();
    DB::setDefaultConnection($conexion);

    try {
        return $callback();
    } finally {
        DB::setDefaultConnection($conexionOriginal);
    }
}

it('aplica y revierte todas las migraciones sin errores', function (): void {
    $migrar = Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
    $revertir = Artisan::call('migrate:reset', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);

    expect($migrar)->toBe(0)
        ->and($revertir)->toBe(0)
        ->and(Schema::connection('migraciones_aisladas')->getTableListing(schemaQualified: false))->toBe(['migrations']);
});

it('suelta la llave foránea de la vacuna antes que su índice único en MariaDB', function (): void {
    config(['database.connections.mariadb_simulada' => [
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'sin_servidor',
        'username' => 'sin_servidor',
        'password' => '',
        'prefix' => '',
    ]]);
    $migracion = require database_path('migrations/2026_11_09_170316_add_inventory_threshold_and_vaccine_product_link.php');

    $sentencias = migracionesConConexion('mariadb_simulada', fn (): array => collect(
        DB::connection('mariadb_simulada')->pretend(fn () => $migracion->down())
    )->pluck('query')->all());

    expect($sentencias)->toBe([
        'alter table `catalogo_vacunas` drop foreign key `catalogo_vacunas_producto_id_foreign`',
        'alter table `catalogo_vacunas` drop index `catalogo_vacunas_producto_id_unique`',
        'alter table `catalogo_vacunas` drop `producto_id`',
        'alter table `productos` drop `stock_optimo`',
    ]);
});
