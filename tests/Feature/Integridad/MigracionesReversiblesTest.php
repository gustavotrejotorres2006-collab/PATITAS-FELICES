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

/**
 * Instancia de la migración de índices únicos de integridad (P-11 y P-21).
 */
function migracionesIndicesUnicos(): object
{
    return require database_path('migrations/2026_11_27_110247_add_unique_constraints_for_integrity.php');
}

/**
 * Indica, por cada índice único de integridad, si existe en la conexión aislada.
 *
 * @return array<string, bool>
 */
function migracionesEstadoIndicesUnicos(): array
{
    $esquema = Schema::connection('migraciones_aisladas');

    return [
        'atenciones' => $esquema->hasIndex('atenciones', 'atenciones_cita_id_unique', 'unique'),
        'profesionales' => $esquema->hasIndex('profesionales', 'profesionales_cedula_profesional_unique', 'unique'),
        'vinculo' => $esquema->hasIndex('mascota_propietario', 'mascota_propietario_mascota_id_propietario_id_unique', 'unique'),
        'principal' => $esquema->hasIndex('mascota_propietario', 'mascota_propietario_principal_activo_unique', 'unique'),
        'columna principal' => $esquema->hasColumn('mascota_propietario', 'principal_activo_mascota_id'),
        'notas' => $esquema->hasIndex('notas_clinicas', 'notas_clinicas_atencion_id_version_unique', 'unique'),
        'cita_servicios' => $esquema->hasIndex('cita_servicios', 'cita_servicios_cita_id_servicio_id_unique', 'unique'),
        'horarios' => $esquema->hasIndex('horarios_profesional', 'horarios_profesional_dia_inicio_unique', 'unique'),
    ];
}

/**
 * Conexión MariaDB sin servidor para generar SQL en modo `pretend`.
 */
function migracionesConfigurarMariadbSimulada(): void
{
    config(['database.connections.mariadb_simulada' => [
        'driver' => 'mariadb',
        'host' => '127.0.0.1',
        'port' => '3306',
        'database' => 'sin_servidor',
        'username' => 'sin_servidor',
        'password' => '',
        'prefix' => '',
    ]]);
}

/**
 * Sentencias DDL (`alter table`) que genera el método indicado de la migración en
 * MariaDB. En `pretend` las lecturas devuelven vacío: la comprobación de
 * duplicados no encuentra nada y el listado de índices llega vacío, por lo que
 * `down()` respalda todas las llaves foráneas iniciales.
 *
 * @return list<string>
 */
function migracionesSentenciasMariadb(object $migracion, string $metodo): array
{
    migracionesConfigurarMariadbSimulada();

    return migracionesConConexion('mariadb_simulada', fn (): array => collect(
        DB::connection('mariadb_simulada')->pretend(fn () => $migracion->{$metodo}())
    )->pluck('query')->filter(fn (string $sql): bool => str_starts_with($sql, 'alter table'))->values()->all());
}

describe('índices únicos de integridad (P-11 y P-21)', function (): void {
    it('los revierte y los vuelve a aplicar en SQLite', function (): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        $creados = migracionesEstadoIndicesUnicos();

        migracionesConConexion('migraciones_aisladas', fn () => migracionesIndicesUnicos()->down());
        $revertidos = migracionesEstadoIndicesUnicos();

        migracionesConConexion('migraciones_aisladas', fn () => migracionesIndicesUnicos()->up());

        expect(array_unique(array_values($creados)))->toBe([true])
            ->and(array_unique(array_values($revertidos)))->toBe([false])
            ->and(migracionesEstadoIndicesUnicos())->toBe($creados);
    });

    it('se detiene sin crear ningún índice si hay duplicados', function (): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        migracionesConConexion('migraciones_aisladas', fn () => migracionesIndicesUnicos()->down());
        DB::connection('migraciones_aisladas')->table('profesionales')->insert([
            ['nombre' => 'Uno', 'cedula_profesional' => 'VET-001'],
            ['nombre' => 'Dos', 'cedula_profesional' => 'VET-001'],
        ]);

        expect(fn () => migracionesConConexion('migraciones_aisladas', fn () => migracionesIndicesUnicos()->up()))
            ->toThrow(RuntimeException::class, 'profesionales_cedula_profesional_unique');
        expect(array_unique(array_values(migracionesEstadoIndicesUnicos())))->toBe([false]);
    });

    it('crea en MariaDB la columna del principal activo como columna generada persistente', function (): void {
        $sentencias = migracionesSentenciasMariadb(migracionesIndicesUnicos(), 'up');

        expect($sentencias)->toContain(
            "alter table `mascota_propietario` add `principal_activo_mascota_id` bigint unsigned as (case when es_principal = 1 and estado = 'activo' then mascota_id end) stored",
            'alter table `mascota_propietario` add unique `mascota_propietario_principal_activo_unique`(`principal_activo_mascota_id`)',
            'alter table `horarios_profesional` add unique `horarios_profesional_dia_inicio_unique`(`profesional_id`, `dia_semana`, `hora_inicio`)',
        );
    });

    it('respalda en MariaDB la llave foránea inicial antes de soltar cada índice único', function (): void {
        $sentencias = migracionesSentenciasMariadb(migracionesIndicesUnicos(), 'down');

        expect($sentencias)->toBe([
            'alter table `mascota_propietario` drop index `mascota_propietario_principal_activo_unique`',
            'alter table `mascota_propietario` drop `principal_activo_mascota_id`',
            'alter table `horarios_profesional` add index `horarios_profesional_profesional_id_foreign`(`profesional_id`)',
            'alter table `horarios_profesional` drop index `horarios_profesional_dia_inicio_unique`',
            'alter table `cita_servicios` add index `cita_servicios_cita_id_foreign`(`cita_id`)',
            'alter table `cita_servicios` drop index `cita_servicios_cita_id_servicio_id_unique`',
            'alter table `notas_clinicas` add index `notas_clinicas_atencion_id_foreign`(`atencion_id`)',
            'alter table `notas_clinicas` drop index `notas_clinicas_atencion_id_version_unique`',
            'alter table `mascota_propietario` add index `mascota_propietario_mascota_id_foreign`(`mascota_id`)',
            'alter table `mascota_propietario` drop index `mascota_propietario_mascota_id_propietario_id_unique`',
            'alter table `profesionales` drop index `profesionales_cedula_profesional_unique`',
            'alter table `atenciones` add index `atenciones_cita_id_foreign`(`cita_id`)',
            'alter table `atenciones` drop index `atenciones_cita_id_unique`',
        ]);
    });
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
