<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrega índices aditivos de rendimiento para las consultas más frecuentes
 * de agenda, expediente clínico, quirófano, inventario y propietarios.
 *
 * No altera columnas ni datos: solo crea índices no únicos.
 */
return new class extends Migration
{
    /**
     * Índices a crear, agrupados por tabla.
     *
     * - citas_inicio_index: agenda diaria y listados filtrados u ordenados por `inicio`.
     * - citas_mascota_inicio_index: historial de citas de una mascota ordenado por fecha.
     * - atenciones_mascota_fecha_index: expediente clínico de una mascota ordenado por `fecha_atencion`.
     * - atenciones_estado_profesional_index: atenciones abiertas o en curso por profesional.
     * - atenciones_cita_id_index: búsqueda de la atención asociada a una cita (SQLite no indexa llaves foráneas).
     * - notas_clinicas_atencion_version_index: última versión de las notas de una atención.
     * - cirugias_estado_programada_index: tablero quirúrgico por estado y fecha programada.
     * - lotes_inventario_producto_estado_caducidad_index: lotes vigentes de un producto por caducidad (FEFO).
     * - mascota_propietario_propietario_estado_index: mascotas activas de un propietario.
     * - bloqueos_agenda_profesional_inicio_index: bloqueos de agenda de un profesional en un rango de fechas.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const INDICES = [
        'citas' => [
            'citas_inicio_index' => ['inicio'],
            'citas_mascota_inicio_index' => ['mascota_id', 'inicio'],
        ],
        'atenciones' => [
            'atenciones_mascota_fecha_index' => ['mascota_id', 'fecha_atencion'],
            'atenciones_estado_profesional_index' => ['estado', 'profesional_id'],
            'atenciones_cita_id_index' => ['cita_id'],
        ],
        'notas_clinicas' => [
            'notas_clinicas_atencion_version_index' => ['atencion_id', 'version'],
        ],
        'cirugias' => [
            'cirugias_estado_programada_index' => ['estado', 'programada_at'],
        ],
        'lotes_inventario' => [
            'lotes_inventario_producto_estado_caducidad_index' => ['producto_id', 'estado', 'fecha_caducidad'],
        ],
        'mascota_propietario' => [
            'mascota_propietario_propietario_estado_index' => ['propietario_id', 'estado'],
        ],
        'bloqueos_agenda' => [
            'bloqueos_agenda_profesional_inicio_index' => ['profesional_id', 'inicio'],
        ],
    ];

    /**
     * Llaves foráneas cuyo índice implícito puede descartar InnoDB (MySQL/MariaDB)
     * al crear un índice nuevo que empieza por la misma columna.
     *
     * Antes de eliminar ese índice nuevo en `down()` se restaura el índice
     * implícito con su nombre original; de lo contrario MariaDB rechazaría el
     * `DROP INDEX` porque la llave foránea se quedaría sin índice.
     *
     * @var array<string, array<string, string>>
     */
    private const INDICES_IMPLICITOS_FK = [
        'citas' => ['citas_mascota_id_foreign' => 'mascota_id'],
        'atenciones' => [
            'atenciones_mascota_id_foreign' => 'mascota_id',
            'atenciones_cita_id_foreign' => 'cita_id',
        ],
        'notas_clinicas' => ['notas_clinicas_atencion_id_foreign' => 'atencion_id'],
        'mascota_propietario' => ['mascota_propietario_propietario_id_foreign' => 'propietario_id'],
        'bloqueos_agenda' => ['bloqueos_agenda_profesional_id_foreign' => 'profesional_id'],
    ];

    /**
     * Crea los índices de rendimiento.
     */
    public function up(): void
    {
        foreach (self::INDICES as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $nombre => $columnas) {
                    $table->index($columnas, $nombre);
                }
            });
        }
    }

    /**
     * Elimina los índices de rendimiento en orden inverso.
     */
    public function down(): void
    {
        $esInnoDb = in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true);

        foreach (array_reverse(self::INDICES, true) as $tabla => $indices) {
            $indicesImplicitos = $esInnoDb ? (self::INDICES_IMPLICITOS_FK[$tabla] ?? []) : [];
            $faltantes = array_filter(
                $indicesImplicitos,
                fn (string $columna, string $nombre): bool => ! Schema::hasIndex($tabla, $nombre),
                ARRAY_FILTER_USE_BOTH,
            );

            Schema::table($tabla, function (Blueprint $table) use ($indices, $faltantes): void {
                foreach ($faltantes as $nombre => $columna) {
                    $table->index($columna, $nombre);
                }

                foreach (array_reverse($indices, true) as $nombre => $columnas) {
                    $table->dropIndex($nombre);
                }
            });
        }
    }
};
