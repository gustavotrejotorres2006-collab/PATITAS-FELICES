<?php

/**
 * Reversibilidad de las migraciones.
 *
 * Se ejecutan sobre una conexión SQLite en memoria propia (`migraciones_aisladas`),
 * independiente de la conexión de pruebas que prepara `RefreshDatabase`, para poder
 * aplicar y revertir el esquema completo sin afectar a otras pruebas.
 *
 * El orden de las sentencias del `down()` de la vinculación vacuna-producto (P-10)
 * y de las migraciones de la Etapa 3 se comprueba además con la gramática de
 * MariaDB en modo `pretend`, que genera el SQL sin conectarse a ningún servidor.
 */

use Illuminate\Database\Schema\Blueprint;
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
 * Huella del esquema de la conexión aislada: por tabla, sus columnas, índices y
 * llaves foráneas con su política de borrado, sin depender del orden de lectura.
 *
 * @return array<string, array{columnas: list<string>, indices: list<string>, llaves: list<string>}>
 */
function migracionesHuellaEsquema(): array
{
    $esquema = Schema::connection('migraciones_aisladas');

    return collect($esquema->getTableListing(schemaQualified: false))
        ->reject(fn (string $tabla): bool => $tabla === 'migrations')
        ->sort()
        ->mapWithKeys(fn (string $tabla): array => [$tabla => [
            'columnas' => collect($esquema->getColumnListing($tabla))->sort()->values()->all(),
            'indices' => collect($esquema->getIndexes($tabla))
                ->map(fn (array $indice): string => $indice['name'].'('.implode(',', $indice['columns']).')'.($indice['unique'] ? ' unique' : ''))
                ->sort()->values()->all(),
            'llaves' => collect($esquema->getForeignKeys($tabla))
                ->map(fn (array $llave): string => implode(',', $llave['columns']).' -> '.$llave['foreign_table'].' on delete '.$llave['on_delete'])
                ->sort()->values()->all(),
        ]])
        ->all();
}

it('revierte con rollback todos los lotes tras migrate:fresh y vuelve a migrar al mismo esquema', function (): void {
    $fresco = Artisan::call('migrate:fresh', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
    $esquemaInicial = migracionesHuellaEsquema();
    $totalMigraciones = DB::connection('migraciones_aisladas')->table('migrations')->count();

    $revertir = Artisan::call('migrate:rollback', [
        '--database' => 'migraciones_aisladas',
        '--step' => $totalMigraciones,
        '--no-interaction' => true,
    ]);
    $tablasTrasRevertir = Schema::connection('migraciones_aisladas')->getTableListing(schemaQualified: false);
    $registrosTrasRevertir = DB::connection('migraciones_aisladas')->table('migrations')->count();

    $remigrar = Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);

    expect($fresco)->toBe(0)
        ->and($totalMigraciones)->toBe(count(glob(database_path('migrations/*.php'))))
        ->and($revertir)->toBe(0)
        ->and($tablasTrasRevertir)->toBe(['migrations'])
        ->and($registrosTrasRevertir)->toBe(0)
        ->and($remigrar)->toBe(0)
        ->and(migracionesHuellaEsquema())->toBe($esquemaInicial);
});

it('revierte cada migración al esquema exacto previo y la vuelve a aplicar igual', function (): void {
    $opciones = ['--database' => 'migraciones_aisladas', '--realpath' => true, '--no-interaction' => true];
    $migraciones = collect(glob(database_path('migrations/*.php')))->sort()->values();
    $diferencias = [];

    Artisan::call('migrate:install', ['--database' => 'migraciones_aisladas']);

    foreach ($migraciones as $archivo) {
        $nombre = basename($archivo, '.php');
        $antes = migracionesHuellaEsquema();

        $aplicada = Artisan::call('migrate', [...$opciones, '--path' => $archivo]);
        $despues = migracionesHuellaEsquema();
        $revertida = Artisan::call('migrate:rollback', [...$opciones, '--path' => $archivo, '--step' => 1]);
        $trasRevertir = migracionesHuellaEsquema();
        $reaplicada = Artisan::call('migrate', [...$opciones, '--path' => $archivo]);

        if ([$aplicada, $revertida, $reaplicada] !== [0, 0, 0]) {
            $diferencias[] = "{$nombre}: código de salida";
        }

        if ($trasRevertir !== $antes) {
            $diferencias[] = "{$nombre}: down() no restaura el esquema previo";
        }

        if (migracionesHuellaEsquema() !== $despues) {
            $diferencias[] = "{$nombre}: up() tras down() produce otro esquema";
        }
    }

    expect($diferencias)->toBe([])
        ->and(DB::connection('migraciones_aisladas')->table('migrations')->pluck('migration')->all())
        ->toBe($migraciones->map(fn (string $archivo): string => basename($archivo, '.php'))->all());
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

describe('gramática MariaDB de las migraciones de la Etapa 3', function (): void {
    it('redefine en MariaDB las llaves del expediente como restrict y su rollback restaura la cascada', function (string $metodo, string $politica): void {
        $migracion = require database_path('migrations/2026_11_27_105112_restrict_delete_on_clinical_record_foreign_keys.php');
        $llaves = [
            'signos_vitales' => ['atencion_id', 'atenciones'],
            'notas_clinicas' => ['atencion_id', 'atenciones'],
            'atencion_diagnosticos' => ['atencion_id', 'atenciones'],
            'cirugias' => ['atencion_id', 'atenciones'],
            'hospitalizaciones' => ['atencion_id', 'atenciones'],
            'cirugia_insumos' => ['cirugia_id', 'cirugias'],
            'monitoreos_hospitalarios' => ['hospitalizacion_id', 'hospitalizaciones'],
        ];

        expect(migracionesSentenciasMariadb($migracion, $metodo))->toBe(collect($llaves)
            ->flatMap(fn (array $llave, string $tabla): array => [
                "alter table `{$tabla}` drop foreign key `{$tabla}_{$llave[0]}_foreign`",
                "alter table `{$tabla}` add constraint `{$tabla}_{$llave[0]}_foreign` foreign key (`{$llave[0]}`) references `{$llave[1]}` (`id`) on delete {$politica}",
            ])
            ->values()
            ->all());
    })->with([
        'up' => ['up', 'restrict'],
        'down' => ['down', 'cascade'],
    ]);

    it('crea en MariaDB los índices de consultas por rango y los revierte respaldando la llave del profesional', function (): void {
        $migracion = require database_path('migrations/2026_11_27_143908_add_range_query_indexes_to_citas_and_atenciones.php');

        expect(migracionesSentenciasMariadb($migracion, 'up'))->toBe([
            'alter table `citas` add index `citas_estado_fin_index`(`estado`, `fin`)',
            'alter table `atenciones` add index `atenciones_profesional_fecha_index`(`profesional_id`, `fecha_atencion`)',
        ])->and(migracionesSentenciasMariadb($migracion, 'down'))->toBe([
            'alter table `atenciones` add index `atenciones_profesional_id_foreign`(`profesional_id`)',
            'alter table `atenciones` drop index `atenciones_profesional_fecha_index`',
            'alter table `citas` drop index `citas_estado_fin_index`',
        ]);
    });
});

describe('gramática MariaDB de la cartilla de vacunación y alergias (P-20)', function (): void {
    it('crea las columnas, llaves e índices y los revierte respaldando la llave de la mascota', function (): void {
        $migracion = require database_path('migrations/2026_11_28_180253_add_cartilla_columns_to_catalogo_vacunas_and_alergias.php');

        expect(migracionesSentenciasMariadb($migracion, 'up'))->toBe([
            'alter table `catalogo_vacunas` add `intervalo_refuerzo_dias` smallint unsigned null',
            'alter table `alergias` add `atencion_id` bigint unsigned null',
            'alter table `alergias` add constraint `alergias_atencion_id_foreign` foreign key (`atencion_id`) references `atenciones` (`id`) on delete restrict',
            'alter table `alergias` add `registrada_por` bigint unsigned null',
            'alter table `alergias` add constraint `alergias_registrada_por_foreign` foreign key (`registrada_por`) references `users` (`id`) on delete set null',
            'alter table `vacunaciones` add index `vacunaciones_mascota_fecha_index`(`mascota_id`, `fecha_aplicacion`)',
            'alter table `alergias` add index `alergias_mascota_activa_index`(`mascota_id`, `activa`)',
        ])->and(migracionesSentenciasMariadb($migracion, 'down'))->toBe([
            'alter table `alergias` add index `alergias_mascota_id_foreign`(`mascota_id`)',
            'alter table `alergias` drop index `alergias_mascota_activa_index`',
            'alter table `vacunaciones` add index `vacunaciones_mascota_id_foreign`(`mascota_id`)',
            'alter table `vacunaciones` drop index `vacunaciones_mascota_fecha_index`',
            'alter table `alergias` drop foreign key `alergias_registrada_por_foreign`',
            'alter table `alergias` drop `registrada_por`',
            'alter table `alergias` drop foreign key `alergias_atencion_id_foreign`',
            'alter table `alergias` drop `atencion_id`',
            'alter table `catalogo_vacunas` drop `intervalo_refuerzo_dias`',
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

describe('caja abierta única por usuario (Etapa 6, funcionalidad 4)', function (): void {
    /**
     * Instancia de la migración de la caja abierta única.
     */
    $migracion = fn (): object => require database_path('migrations/2026_12_03_133356_add_caja_abierta_unica_to_cajas.php');

    /**
     * Indica si existen la columna generada y su índice único en la conexión aislada.
     *
     * @return array{columna: bool, indice: bool}
     */
    $estado = fn (): array => [
        'columna' => Schema::connection('migraciones_aisladas')->hasColumn('cajas', 'abierta_usuario_id'),
        'indice' => Schema::connection('migraciones_aisladas')->hasIndex('cajas', 'cajas_abierta_usuario_id_unique', 'unique'),
    ];

    it('la revierte y la vuelve a aplicar en SQLite', function () use ($migracion, $estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        $creada = $estado();

        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->down());
        $revertida = $estado();

        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->up());

        expect($creada)->toBe(['columna' => true, 'indice' => true])
            ->and($revertida)->toBe(['columna' => false, 'indice' => false])
            ->and($estado())->toBe($creada);
    });

    it('se detiene sin DDL si un usuario ya tiene dos cajas abiertas', function () use ($migracion, $estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->down());
        $conexion = DB::connection('migraciones_aisladas');
        $usuarioId = $conexion->table('users')->insertGetId(['name' => 'Caja', 'email' => 'caja@ejemplo.test', 'password' => 'x']);
        $fila = ['usuario_id' => $usuarioId, 'abierta_at' => '2026-12-03 09:00:00', 'monto_inicial' => 0, 'estado' => 'abierta'];
        $conexion->table('cajas')->insert([$fila, $fila]);

        expect(fn () => migracionesConConexion('migraciones_aisladas', fn () => $migracion()->up()))
            ->toThrow(RuntimeException::class, 'más de una caja abierta');
        expect($estado())->toBe(['columna' => false, 'indice' => false]);
    });

    it('crea en MariaDB la columna generada persistente y la revierte soltando antes el índice', function () use ($migracion): void {
        expect(migracionesSentenciasMariadb($migracion(), 'up'))->toBe([
            "alter table `cajas` add `abierta_usuario_id` bigint unsigned as (case when estado = 'abierta' then usuario_id end) stored",
            'alter table `cajas` add unique `cajas_abierta_usuario_id_unique`(`abierta_usuario_id`)',
        ])->and(migracionesSentenciasMariadb($migracion(), 'down'))->toBe([
            'alter table `cajas` drop index `cajas_abierta_usuario_id_unique`',
            'alter table `cajas` drop `abierta_usuario_id`',
        ]);
    });
});

describe('índices redundantes de atenciones y notas clínicas', function (): void {
    /**
     * Instancia de la migración que elimina los índices redundantes.
     */
    $migracion = fn (): object => require database_path('migrations/2026_12_08_220915_drop_redundant_indexes_from_atenciones_and_notas_clinicas.php');

    /**
     * Indica si existe cada índice redundante en la conexión aislada.
     *
     * @return array{cita: bool, notas: bool}
     */
    $estado = fn (): array => [
        'cita' => Schema::connection('migraciones_aisladas')->hasIndex('atenciones', 'atenciones_cita_id_index'),
        'notas' => Schema::connection('migraciones_aisladas')->hasIndex('notas_clinicas', 'notas_clinicas_atencion_version_index'),
    ];

    it('es idempotente en ambos sentidos en SQLite', function () use ($migracion, $estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->up());
        $trasSubir = $estado();

        migracionesConConexion('migraciones_aisladas', function () use ($migracion): void {
            $migracion()->down();
            $migracion()->down();
        });

        expect($trasSubir)->toBe(['cita' => false, 'notas' => false])
            ->and($estado())->toBe(['cita' => true, 'notas' => true]);
    });

    it('conserva el índice si ningún otro índice lo cubre', function () use ($migracion, $estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);

        migracionesConConexion('migraciones_aisladas', function () use ($migracion): void {
            $migracion()->down();
            Schema::table('atenciones', fn (Blueprint $table) => $table->dropUnique('atenciones_cita_id_unique'));
            $migracion()->up();
        });

        expect($estado())->toBe(['cita' => true, 'notas' => false]);
    });

    it('vuelve a crear en MariaDB los índices redundantes al revertir', function () use ($migracion): void {
        expect(migracionesSentenciasMariadb($migracion(), 'down'))->toBe([
            'alter table `notas_clinicas` add index `notas_clinicas_atencion_version_index`(`atencion_id`, `version`)',
            'alter table `atenciones` add index `atenciones_cita_id_index`(`cita_id`)',
        ]);
    });
});

describe('ventas ligadas a citas y atenciones (Etapa 6, funcionalidad 5)', function (): void {
    $migracion = fn (): object => require database_path('migrations/2026_12_03_135055_add_atencion_cita_to_ventas.php');

    it('crea en MariaDB las llaves restrict y los índices, y los revierte respaldando las llaves de caja y usuario', function () use ($migracion): void {
        expect(migracionesSentenciasMariadb($migracion(), 'up'))->toBe([
            'alter table `ventas` add `cita_id` bigint unsigned null',
            'alter table `ventas` add constraint `ventas_cita_id_foreign` foreign key (`cita_id`) references `citas` (`id`) on delete restrict',
            'alter table `ventas` add `atencion_id` bigint unsigned null',
            'alter table `ventas` add constraint `ventas_atencion_id_foreign` foreign key (`atencion_id`) references `atenciones` (`id`) on delete restrict',
            'alter table `ventas` add index `ventas_fecha_index`(`fecha`)',
            'alter table `ventas` add index `ventas_usuario_fecha_index`(`usuario_id`, `fecha`)',
            'alter table `ventas` add index `ventas_caja_estado_index`(`caja_id`, `estado`)',
        ])->and(migracionesSentenciasMariadb($migracion(), 'down'))->toBe([
            'alter table `ventas` add index `ventas_caja_id_foreign`(`caja_id`)',
            'alter table `ventas` drop index `ventas_caja_estado_index`',
            'alter table `ventas` add index `ventas_usuario_id_foreign`(`usuario_id`)',
            'alter table `ventas` drop index `ventas_usuario_fecha_index`',
            'alter table `ventas` drop index `ventas_fecha_index`',
            'alter table `ventas` drop foreign key `ventas_atencion_id_foreign`',
            'alter table `ventas` drop `atencion_id`',
            'alter table `ventas` drop foreign key `ventas_cita_id_foreign`',
            'alter table `ventas` drop `cita_id`',
        ]);
    });

    it('define en SQLite las llaves de cita y atención como restrict', function (): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        $llaves = collect(Schema::connection('migraciones_aisladas')->getForeignKeys('ventas'))
            ->mapWithKeys(fn (array $llave): array => [$llave['columns'][0] => $llave['on_delete']]);

        expect($llaves->only(['cita_id', 'atencion_id'])->all())->toEqual(['cita_id' => 'restrict', 'atencion_id' => 'restrict']);
    });
});

describe('fusión de propietarios y mascotas duplicados (Etapa 7)', function (): void {
    $migracion = fn (): object => require database_path('migrations/2026_12_08_221937_add_fusion_columns_to_propietarios_and_mascotas_table.php');

    it('crea en MariaDB las llaves de fusión y las revierte antes que sus columnas', function () use ($migracion): void {
        $sentencias = fn (string $tabla): array => [
            "alter table `{$tabla}` add `fusionado_en_id` bigint unsigned null",
            "alter table `{$tabla}` add constraint `{$tabla}_fusionado_en_id_foreign` foreign key (`fusionado_en_id`) references `{$tabla}` (`id`) on delete restrict",
            "alter table `{$tabla}` add `fusionado_at` timestamp null",
            "alter table `{$tabla}` add `fusionado_por` bigint unsigned null",
            "alter table `{$tabla}` add constraint `{$tabla}_fusionado_por_foreign` foreign key (`fusionado_por`) references `users` (`id`) on delete set null",
        ];

        expect(migracionesSentenciasMariadb($migracion(), 'up'))->toBe([...$sentencias('propietarios'), ...$sentencias('mascotas')])
            ->and(migracionesSentenciasMariadb($migracion(), 'down'))->toBe(collect(['mascotas', 'propietarios'])
            ->flatMap(fn (string $tabla): array => [
                "alter table `{$tabla}` drop foreign key `{$tabla}_fusionado_por_foreign`",
                "alter table `{$tabla}` drop `fusionado_por`",
                "alter table `{$tabla}` drop `fusionado_at`",
                "alter table `{$tabla}` drop foreign key `{$tabla}_fusionado_en_id_foreign`",
                "alter table `{$tabla}` drop `fusionado_en_id`",
            ])
            ->all());
    });

    it('conserva en SQLite los registros que dependen de propietarios y mascotas al reconstruir las tablas', function () use ($migracion): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->down());
        $conexion = DB::connection('migraciones_aisladas');
        $propietarioId = $conexion->table('propietarios')->insertGetId(['codigo' => 'P-1', 'nombre' => 'Ana']);
        $mascotaId = $conexion->table('mascotas')->insertGetId(['codigo' => 'M-1', 'nombre' => 'Firulais', 'especie' => 'perro']);
        $conexion->table('mascota_propietario')->insert(['mascota_id' => $mascotaId, 'propietario_id' => $propietarioId]);
        $conexion->table('permisos_mascota')->insert(['mascota_id' => $mascotaId, 'propietario_id' => $propietarioId, 'permiso' => 'ver']);

        migracionesConConexion('migraciones_aisladas', fn () => $migracion()->up());

        expect($conexion->table('mascota_propietario')->count())->toBe(1)
            ->and($conexion->table('permisos_mascota')->count())->toBe(1);
    });

    it('impide en SQLite borrar el registro destino de una fusión y anula el usuario que la ejecutó', function (): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);
        $llaves = collect(['propietarios', 'mascotas'])->mapWithKeys(fn (string $tabla): array => [
            $tabla => collect(Schema::connection('migraciones_aisladas')->getForeignKeys($tabla))
                ->filter(fn (array $llave): bool => str_starts_with($llave['columns'][0], 'fusionado_'))
                ->mapWithKeys(fn (array $llave): array => [$llave['columns'][0] => $llave['foreign_table'].' on delete '.$llave['on_delete']])
                ->sortKeys()
                ->all(),
        ]);

        expect($llaves->all())->toEqual([
            'propietarios' => ['fusionado_en_id' => 'propietarios on delete restrict', 'fusionado_por' => 'users on delete set null'],
            'mascotas' => ['fusionado_en_id' => 'mascotas on delete restrict', 'fusionado_por' => 'users on delete set null'],
        ]);
    });
});

describe('teléfono normalizado de propietarios (Etapa 7)', function (): void {
    it('crea en MariaDB la columna y su índice, y los revierte soltando antes el índice', function (): void {
        $migracion = require database_path('migrations/2026_12_08_221936_add_telefono_normalizado_to_propietarios_table.php');

        expect(migracionesSentenciasMariadb($migracion, 'up'))->toBe([
            'alter table `propietarios` add `telefono_normalizado` varchar(10) null',
            'alter table `propietarios` add index `propietarios_telefono_normalizado_index`(`telefono_normalizado`)',
        ])->and(migracionesSentenciasMariadb($migracion, 'down'))->toBe([
            'alter table `propietarios` drop index `propietarios_telefono_normalizado_index`',
            'alter table `propietarios` drop `telefono_normalizado`',
        ]);
    });
});

describe('eliminación del microchip de mascotas', function (): void {
    $migracion = fn (): object => require database_path('migrations/2026_12_08_230255_drop_microchip_from_mascotas_table.php');

    /**
     * Indica si existen la columna y su índice único en la conexión aislada.
     *
     * @return array{columna: bool, indice: bool}
     */
    $estado = fn (): array => [
        'columna' => Schema::connection('migraciones_aisladas')->hasColumn('mascotas', 'microchip'),
        'indice' => Schema::connection('migraciones_aisladas')->hasIndex('mascotas', 'mascotas_microchip_unique', 'unique'),
    ];

    it('deja la tabla sin la columna ni su índice tras migrar', function () use ($estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);

        expect($estado())->toBe(['columna' => false, 'indice' => false]);
    });

    it('es idempotente en ambos sentidos en SQLite', function () use ($migracion, $estado): void {
        Artisan::call('migrate', ['--database' => 'migraciones_aisladas', '--no-interaction' => true]);

        migracionesConConexion('migraciones_aisladas', function () use ($migracion): void {
            $migracion()->down();
            $migracion()->down();
        });
        $trasRevertir = $estado();

        migracionesConConexion('migraciones_aisladas', function () use ($migracion): void {
            $migracion()->up();
            $migracion()->up();
        });

        expect($trasRevertir)->toBe(['columna' => true, 'indice' => true])
            ->and($estado())->toBe(['columna' => false, 'indice' => false]);
    });

    it('recrea en MariaDB la columna después de color y su índice único al revertir', function () use ($migracion): void {
        expect(migracionesSentenciasMariadb($migracion(), 'down'))->toBe([
            'alter table `mascotas` add `microchip` varchar(255) null after `color`',
            'alter table `mascotas` add unique `mascotas_microchip_unique`(`microchip`)',
        ]);
    });
});
