<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Elimina dos índices de rendimiento que quedaron redundantes.
 *
 * La migración `2026_11_23_115257_add_performance_indexes` creó, en todos los
 * motores, `atenciones_cita_id_index (cita_id)` y
 * `notas_clinicas_atencion_version_index (atencion_id, version)`. Después,
 * `2026_11_27_110247_add_unique_constraints_for_integrity` agregó los índices
 * únicos `atenciones_cita_id_unique (cita_id)` y
 * `notas_clinicas_atencion_id_version_unique (atencion_id, version)`, con las
 * mismas columnas en el mismo orden. Cada índice único resuelve las mismas
 * búsquedas y, en MariaDB/InnoDB, respalda la llave foránea de su primera
 * columna (`atenciones.cita_id` y `notas_clinicas.atencion_id`), por lo que el
 * `DROP INDEX` no deja ninguna llave foránea sin índice.
 *
 * Por seguridad, un índice solo se elimina si existe y si otro índice de la
 * misma tabla empieza por sus mismas columnas; `down()` lo vuelve a crear solo
 * si no existe. No modifica columnas ni datos.
 */
return new class extends Migration
{
    /**
     * Índices redundantes: tabla => [nombre del índice => columnas].
     *
     * @var array<string, array<string, list<string>>>
     */
    private const REDUNDANTES = [
        'atenciones' => ['atenciones_cita_id_index' => ['cita_id']],
        'notas_clinicas' => ['notas_clinicas_atencion_version_index' => ['atencion_id', 'version']],
    ];

    /**
     * Elimina los índices redundantes que estén cubiertos por otro índice.
     */
    public function up(): void
    {
        foreach (self::REDUNDANTES as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                if (! Schema::hasIndex($tabla, $nombre) || ! $this->estaCubierto($tabla, $nombre, $columnas)) {
                    continue;
                }

                Schema::table($tabla, function (Blueprint $table) use ($nombre): void {
                    $table->dropIndex($nombre);
                });
            }
        }
    }

    /**
     * Vuelve a crear los índices redundantes que no existan.
     */
    public function down(): void
    {
        foreach (array_reverse(self::REDUNDANTES, true) as $tabla => $indices) {
            foreach ($indices as $nombre => $columnas) {
                if (Schema::hasIndex($tabla, $nombre)) {
                    continue;
                }

                Schema::table($tabla, function (Blueprint $table) use ($nombre, $columnas): void {
                    $table->index($columnas, $nombre);
                });
            }
        }
    }

    /**
     * Indica si otro índice de la tabla, distinto de `$nombre`, empieza por las
     * mismas columnas en el mismo orden (prefijo izquierdo). Ese índice atiende
     * las mismas consultas y respalda la llave foránea de la primera columna.
     *
     * @param  list<string>  $columnas
     */
    private function estaCubierto(string $tabla, string $nombre, array $columnas): bool
    {
        return collect(Schema::getIndexes($tabla))->contains(
            fn (array $indice): bool => $indice['name'] !== $nombre
                && array_slice($indice['columns'], 0, count($columnas)) === $columnas,
        );
    }
};
