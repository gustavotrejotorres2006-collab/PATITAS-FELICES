<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cartilla de vacunación y alergias por mascota (P-20).
 *
 * - `catalogo_vacunas.intervalo_refuerzo_dias`: días entre una aplicación y su
 *   refuerzo; con él `ClinicaService::recordAppointment()` calcula la
 *   `proxima_fecha` de la vacunación. Nulo = la vacuna no tiene refuerzo definido.
 * - `alergias.atencion_id`: atención en la que se registró la alergia. Usa
 *   `restrictOnDelete`: la alergia es historial clínico y una atención que la
 *   originó no debe poder borrarse físicamente (misma regla de P-09 que las
 *   notas y diagnósticos); con `nullOnDelete` se perdería en silencio la
 *   trazabilidad del registro. El modelo `Atencion` lo refuerza al incluir
 *   `alergias` en `RELACIONES_HISTORIAL`.
 * - `alergias.registrada_por`: usuario que registró la alergia. Usa
 *   `nullOnDelete`, igual que `vacunaciones.aplicada_por` y
 *   `atenciones.cerrada_por`: eliminar un usuario no debe bloquearse ni borrar
 *   la alergia.
 * - Índices `vacunaciones_mascota_fecha_index (mascota_id, fecha_aplicacion)`
 *   para el historial de vacunas de la cartilla (ordenado por fecha) y
 *   `alergias_mascota_activa_index (mascota_id, activa)` para las alergias
 *   activas de una mascota.
 *
 * Es aditiva: las columnas nuevas son anulables y no requieren backfill.
 */
return new class extends Migration
{
    /**
     * Índices compuestos nuevos: tabla => [nombre => columnas]. Todos empiezan
     * por la llave foránea `mascota_id`.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const INDICES = [
        'vacunaciones' => [
            'vacunaciones_mascota_fecha_index' => ['mascota_id', 'fecha_aplicacion'],
        ],
        'alergias' => [
            'alergias_mascota_activa_index' => ['mascota_id', 'activa'],
        ],
    ];

    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('catalogo_vacunas', function (Blueprint $table): void {
            $table->unsignedSmallInteger('intervalo_refuerzo_dias')->nullable();
        });

        Schema::table('alergias', function (Blueprint $table): void {
            $table->foreignId('atencion_id')->nullable()->constrained('atenciones')->restrictOnDelete();
            $table->foreignId('registrada_por')->nullable()->constrained('users')->nullOnDelete();
        });

        foreach (self::INDICES as $tabla => $indices) {
            Schema::table($tabla, function (Blueprint $table) use ($indices): void {
                foreach ($indices as $nombre => $columnas) {
                    $table->index($columnas, $nombre);
                }
            });
        }
    }

    /**
     * Revierte la migración en orden inverso.
     *
     * Antes de soltar cada índice compuesto se respalda la llave foránea
     * `mascota_id` (InnoDB rechaza el `DROP INDEX` del único índice que la
     * sostiene, error 1553; lección de P-10), y las llaves foráneas nuevas se
     * eliminan antes que sus columnas (`dropConstrainedForeignId`).
     */
    public function down(): void
    {
        foreach (array_reverse(self::INDICES, true) as $tabla => $indices) {
            foreach (array_keys($indices) as $nombre) {
                $this->respaldarLlaveForanea($tabla, 'mascota_id', $nombre);

                Schema::table($tabla, function (Blueprint $table) use ($nombre): void {
                    $table->dropIndex($nombre);
                });
            }
        }

        Schema::table('alergias', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('registrada_por');
            $table->dropConstrainedForeignId('atencion_id');
        });

        Schema::table('catalogo_vacunas', function (Blueprint $table): void {
            $table->dropColumn('intervalo_refuerzo_dias');
        });
    }

    /**
     * En MariaDB/MySQL, crea el índice `{tabla}_{columna}_foreign` cuando ningún
     * otro índice distinto de `$indiceAEliminar` empieza por la columna de la
     * llave foránea; sin él, InnoDB rechazaría el `DROP INDEX`.
     */
    private function respaldarLlaveForanea(string $tabla, string $columna, string $indiceAEliminar): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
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
};
