<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para las consultas por rango que no cubre ningún índice previo.
 *
 * - `citas_estado_fin_index (estado, fin)`: periodo «Sin resolver» de la agenda
 *   (`CitaController::index()`), que filtra `estado IN (pendiente, confirmada)`
 *   y `fin < ahora`. Ningún índice de `citas` empieza por `estado` ni contiene
 *   `fin`; con este índice se leen solo las citas abiertas ya terminadas, en
 *   lugar de todas las abiertas (incluidas las futuras).
 * - `atenciones_profesional_fecha_index (profesional_id, fecha_atencion)`:
 *   listado de expedientes del veterinario (`AtencionController::expedientes()`),
 *   que filtra por `profesional_id`, opcionalmente por un rango semiabierto de
 *   `fecha_atencion` y ordena por `fecha_atencion` descendente. El índice
 *   `atenciones_estado_profesional_index` empieza por `estado`, que en ese
 *   listado es opcional, y no contiene la fecha.
 *
 * No altera columnas ni datos: solo crea índices no únicos.
 */
return new class extends Migration
{
    /**
     * Índices a crear: tabla => [nombre del índice => columnas].
     *
     * @var array<string, array<string, list<string>>>
     */
    private const INDICES = [
        'citas' => [
            'citas_estado_fin_index' => ['estado', 'fin'],
        ],
        'atenciones' => [
            'atenciones_profesional_fecha_index' => ['profesional_id', 'fecha_atencion'],
        ],
    ];

    /**
     * Columnas iniciales de los índices nuevos que son llaves foráneas.
     *
     * InnoDB (MariaDB/MySQL) puede descartar el índice implícito de la llave al
     * crear otro que empiece por la misma columna; antes de eliminar el índice
     * nuevo en `down()` se garantiza que quede otro que la respalde (lección de P-10).
     *
     * @var array<string, string>
     */
    private const LLAVES_INICIALES = [
        'atenciones' => 'profesional_id',
    ];

    /**
     * Crea los índices.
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
     * Elimina los índices en orden inverso, respaldando antes la llave foránea.
     */
    public function down(): void
    {
        foreach (array_reverse(self::INDICES, true) as $tabla => $indices) {
            foreach (array_keys($indices) as $nombre) {
                $this->respaldarLlaveForanea($tabla, $nombre);

                Schema::table($tabla, function (Blueprint $table) use ($nombre): void {
                    $table->dropIndex($nombre);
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
};
