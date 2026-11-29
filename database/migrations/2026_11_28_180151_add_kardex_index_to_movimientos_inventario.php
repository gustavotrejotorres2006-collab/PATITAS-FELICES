<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índice del kardex por producto (P-14).
 *
 * `movimientos_inventario_producto_fecha_index (producto_id, created_at)`
 * cubre `InventarioService::kardex()`, que filtra por `producto_id`, opcionalmente
 * por un rango semiabierto de `created_at` y ordena por `created_at`, y el cálculo
 * del saldo inicial del periodo (`created_at < desde`). El índice implícito de la
 * llave foránea solo contiene `producto_id` y obliga a ordenar todos los
 * movimientos del producto.
 *
 * No altera columnas ni datos: solo crea un índice no único.
 */
return new class extends Migration
{
    /**
     * Tabla e índice que crea la migración.
     */
    private const TABLA = 'movimientos_inventario';

    private const INDICE = 'movimientos_inventario_producto_fecha_index';

    /**
     * Columna inicial del índice nuevo, que es llave foránea.
     */
    private const LLAVE_INICIAL = 'producto_id';

    /**
     * Crea el índice del kardex.
     */
    public function up(): void
    {
        Schema::table(self::TABLA, function (Blueprint $table): void {
            $table->index(['producto_id', 'created_at'], self::INDICE);
        });
    }

    /**
     * Elimina el índice del kardex respaldando antes la llave foránea.
     *
     * InnoDB (MariaDB/MySQL) puede descartar el índice implícito de la llave al
     * crear otro que empiece por la misma columna; sin otro índice que la
     * respalde rechazaría el `DROP INDEX` (lección de P-10).
     */
    public function down(): void
    {
        $this->respaldarLlaveForanea();

        Schema::table(self::TABLA, function (Blueprint $table): void {
            $table->dropIndex(self::INDICE);
        });
    }

    /**
     * En MariaDB/MySQL, crea el índice `movimientos_inventario_producto_id_foreign`
     * cuando ningún otro índice distinto del que se elimina empieza por `producto_id`.
     */
    private function respaldarLlaveForanea(): void
    {
        if (! in_array(Schema::getConnection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        $respaldada = collect(Schema::getIndexes(self::TABLA))->contains(
            fn (array $indice): bool => $indice['name'] !== self::INDICE && ($indice['columns'][0] ?? null) === self::LLAVE_INICIAL,
        );

        if (! $respaldada) {
            Schema::table(self::TABLA, function (Blueprint $table): void {
                $table->index(self::LLAVE_INICIAL, self::TABLA.'_'.self::LLAVE_INICIAL.'_foreign');
            });
        }
    }
};
