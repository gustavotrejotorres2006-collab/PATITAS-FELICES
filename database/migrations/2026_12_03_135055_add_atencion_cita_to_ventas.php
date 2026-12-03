<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventas ligadas a citas y atenciones (Etapa 6, funcionalidad 5: Ventas).
 *
 * - `ventas.cita_id` y `ventas.atencion_id`: cita o atención que se cobra
 *   (opcionales). Usan `restrictOnDelete`: una venta es un registro contable y
 *   perder en silencio a qué cita o atención correspondía (`nullOnDelete`)
 *   rompería la trazabilidad del cobro; las atenciones ya son historial
 *   protegido (P-09) y las citas no se borran físicamente desde la aplicación.
 * - Índices:
 *   · `ventas_fecha_index (fecha)`: listado del Administrador ordenado y
 *     filtrado por fecha.
 *   · `ventas_usuario_fecha_index (usuario_id, fecha)`: listado de la
 *     Recepcionista (solo sus ventas) ordenado por fecha.
 *   · `ventas_caja_estado_index (caja_id, estado)`: arqueo de caja
 *     (`CajaService::calcularArqueo()` une pagos con ventas por `caja_id`).
 *
 * Es aditiva: las columnas nuevas son anulables y no requieren backfill.
 */
return new class extends Migration
{
    /**
     * Índices nuevos: nombre => columnas.
     *
     * @var array<string, list<string>>
     */
    private const INDICES = [
        'ventas_fecha_index' => ['fecha'],
        'ventas_usuario_fecha_index' => ['usuario_id', 'fecha'],
        'ventas_caja_estado_index' => ['caja_id', 'estado'],
    ];

    /**
     * Columnas iniciales de los índices nuevos que son llaves foráneas
     * existentes (y deben quedar respaldadas al revertir en MariaDB).
     *
     * @var array<string, string>
     */
    private const LLAVES_INICIALES = [
        'ventas_usuario_fecha_index' => 'usuario_id',
        'ventas_caja_estado_index' => 'caja_id',
    ];

    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->foreignId('cita_id')->nullable()->constrained('citas')->restrictOnDelete();
            $table->foreignId('atencion_id')->nullable()->constrained('atenciones')->restrictOnDelete();
        });

        Schema::table('ventas', function (Blueprint $table): void {
            foreach (self::INDICES as $nombre => $columnas) {
                $table->index($columnas, $nombre);
            }
        });
    }

    /**
     * Revierte la migración en orden inverso.
     *
     * Antes de soltar cada índice que empieza por una llave foránea se
     * respalda esa llave (InnoDB rechaza el `DROP INDEX` del único índice que
     * la sostiene, error 1553; lección de P-10), y las llaves nuevas se
     * eliminan antes que sus columnas (`dropConstrainedForeignId`).
     */
    public function down(): void
    {
        foreach (array_reverse(array_keys(self::INDICES)) as $nombre) {
            $this->respaldarLlaveForanea($nombre);

            Schema::table('ventas', function (Blueprint $table) use ($nombre): void {
                $table->dropIndex($nombre);
            });
        }

        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('atencion_id');
            $table->dropConstrainedForeignId('cita_id');
        });
    }

    /**
     * En MariaDB/MySQL, crea el índice `ventas_{columna}_foreign` cuando ningún
     * otro índice distinto de `$indiceAEliminar` empieza por la columna de la
     * llave foránea; sin él, InnoDB rechazaría el `DROP INDEX`.
     */
    private function respaldarLlaveForanea(string $indiceAEliminar): void
    {
        $columna = self::LLAVES_INICIALES[$indiceAEliminar] ?? null;

        if ($columna === null || ! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $respaldada = collect(Schema::getIndexes('ventas'))->contains(
            fn (array $indice): bool => $indice['name'] !== $indiceAEliminar && ($indice['columns'][0] ?? null) === $columna,
        );

        if (! $respaldada) {
            Schema::table('ventas', function (Blueprint $table) use ($columna): void {
                $table->index($columna, "ventas_{$columna}_foreign");
            });
        }
    }
};
