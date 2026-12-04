<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Índices únicos de integridad (P-11 y P-21).
 *
 * Lleva a la base de datos reglas que hoy solo garantiza la aplicación:
 *
 * - `atenciones.cita_id`: una cita se atiende una sola vez (los NULL no chocan).
 * - `profesionales.cedula_profesional`: cédula única (los NULL no chocan).
 * - `mascota_propietario (mascota_id, propietario_id)`: un vínculo por pareja.
 * - `mascota_propietario.principal_activo_mascota_id`: columna generada que vale
 *   `mascota_id` solo en el vínculo activo y principal, y NULL en los demás; su
 *   índice único garantiza un único propietario principal activo por mascota sin
 *   índices parciales (MariaDB no los admite). En SQLite es VIRTUAL, porque
 *   `ALTER TABLE ADD COLUMN` no admite columnas STORED; en MariaDB/MySQL es STORED
 *   (PERSISTENT), cuyo índice único está soportado en todas las versiones.
 * - `notas_clinicas (atencion_id, version)`: versión lineal por atención.
 * - `cita_servicios (cita_id, servicio_id)`: un servicio una vez por cita.
 * - `horarios_profesional (profesional_id, dia_semana, hora_inicio)`: sin tramos
 *   repetidos; admite varios tramos el mismo día con distinta hora de inicio.
 *
 * Antes de cualquier DDL se comprueba que no haya duplicados; si los hay, la
 * migración se detiene sin modificar nada (MariaDB no revierte el DDL, y una
 * aplicación parcial dejaría la migración sin registrar con índices ya creados).
 *
 * No modifica ni elimina datos.
 */
return new class extends Migration
{
    /**
     * Índices únicos a crear: tabla => [nombre del índice => columnas].
     *
     * El índice de horarios lleva nombre explícito porque el generado por Laravel
     * supera los 64 caracteres que admite MariaDB.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const UNICOS = [
        'atenciones' => ['atenciones_cita_id_unique' => ['cita_id']],
        'profesionales' => ['profesionales_cedula_profesional_unique' => ['cedula_profesional']],
        'mascota_propietario' => ['mascota_propietario_mascota_id_propietario_id_unique' => ['mascota_id', 'propietario_id']],
        'notas_clinicas' => ['notas_clinicas_atencion_id_version_unique' => ['atencion_id', 'version']],
        'cita_servicios' => ['cita_servicios_cita_id_servicio_id_unique' => ['cita_id', 'servicio_id']],
        'horarios_profesional' => ['horarios_profesional_dia_inicio_unique' => ['profesional_id', 'dia_semana', 'hora_inicio']],
    ];

    /**
     * Columnas iniciales de los índices únicos que son llaves foráneas.
     *
     * InnoDB puede descartar el índice implícito de la llave al crear otro que
     * empiece por la misma columna; antes de eliminar el índice único en `down()`
     * se garantiza que quede otro índice que la respalde (lección de P-10).
     *
     * @var array<string, string>
     */
    private const LLAVES_INICIALES = [
        'atenciones' => 'cita_id',
        'mascota_propietario' => 'mascota_id',
        'notas_clinicas' => 'atencion_id',
        'cita_servicios' => 'cita_id',
        'horarios_profesional' => 'profesional_id',
    ];

    private const COLUMNA_PRINCIPAL = 'principal_activo_mascota_id';

    private const INDICE_PRINCIPAL = 'mascota_propietario_principal_activo_unique';

    private const EXPRESION_PRINCIPAL = "case when es_principal = 1 and estado = 'activo' then mascota_id end";

    /**
     * Crea los índices únicos tras comprobar que no hay duplicados.
     */
    public function up(): void
    {
        $this->detenerSiHayDuplicados();

        foreach (self::UNICOS as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $nombre => $columnas) {
                    $table->unique($columnas, $nombre);
                }
            });
        }

        Schema::table('mascota_propietario', function (Blueprint $table): void {
            $columna = $table->unsignedBigInteger(self::COLUMNA_PRINCIPAL)->nullable();

            Schema::getConnection()->getDriverName() === 'sqlite'
                ? $columna->virtualAs(self::EXPRESION_PRINCIPAL)
                : $columna->storedAs(self::EXPRESION_PRINCIPAL);
        });

        Schema::table('mascota_propietario', function (Blueprint $table): void {
            $table->unique(self::COLUMNA_PRINCIPAL, self::INDICE_PRINCIPAL);
        });
    }

    /**
     * Elimina los índices únicos y la columna generada en orden inverso.
     */
    public function down(): void
    {
        Schema::table('mascota_propietario', function (Blueprint $table): void {
            $table->dropUnique(self::INDICE_PRINCIPAL);
        });

        Schema::table('mascota_propietario', function (Blueprint $table): void {
            $table->dropColumn(self::COLUMNA_PRINCIPAL);
        });

        foreach (array_reverse(self::UNICOS, true) as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                $this->respaldarLlaveForanea($tabla, $nombre);

                Schema::table($tabla, function (Blueprint $table) use ($nombre): void {
                    $table->dropUnique($nombre);
                });
            }
        }
    }

    /**
     * En MariaDB/MySQL, crea el índice `{tabla}_{columna}_foreign` cuando ningún
     * otro índice distinto de `$indiceAEliminar` empieza por la columna de la
     * llave foránea; sin él, InnoDB rechazaría el `DROP INDEX`.
     */
    private function respaldarLlaveForanea(string $tabla, string $indiceAEliminar): void
    {
        $columna = self::LLAVES_INICIALES[$tabla] ?? null;

        if ($columna === null || ! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $respaldada = collect(Schema::getIndexes($tabla))->contains(
            fn (array $indice): bool => $indice['name'] !== $indiceAEliminar && ($indice['columns'][0] ?? null) === $columna,
        );

        if (! $respaldada) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla, $columna): void {
                $table->index($columna, "{$tabla}_{$columna}_foreign");
            });
        }
    }

    /**
     * Lanza una excepción, antes de cualquier DDL, si alguna tabla tiene filas
     * que violarían los índices únicos nuevos. En modo `pretend`
     * (`migrate --pretend`) no consulta datos: solo se genera el SQL.
     *
     * @throws RuntimeException
     */
    private function detenerSiHayDuplicados(): void
    {
        if (DB::pretending()) {
            return;
        }

        $conDuplicados = [];

        foreach (self::UNICOS as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                $consulta = DB::table($tabla)->select($columnas)->groupBy($columnas)->havingRaw('count(*) > 1');

                foreach ($columnas as $columna) {
                    $consulta->whereNotNull($columna);
                }

                if ($consulta->exists()) {
                    $conDuplicados[] = $nombre;
                }
            }
        }

        $principalesDuplicados = DB::table('mascota_propietario')
            ->select('mascota_id')
            ->where('es_principal', true)
            ->where('estado', 'activo')
            ->groupBy('mascota_id')
            ->havingRaw('count(*) > 1')
            ->exists();

        if ($principalesDuplicados) {
            $conDuplicados[] = self::INDICE_PRINCIPAL;
        }

        if ($conDuplicados !== []) {
            throw new RuntimeException(
                'Hay filas duplicadas que impiden crear los índices únicos: '.implode(', ', $conDuplicados)
                .'. Depura los datos con las consultas de detección y vuelve a ejecutar la migración.',
            );
        }
    }
};
