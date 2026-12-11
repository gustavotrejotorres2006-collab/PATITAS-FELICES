<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Trazabilidad de la fusión de propietarios y mascotas duplicados (Etapa 7).
 *
 * La fusión es irreversible y el duplicado no se borra: queda con
 * `estado = 'inactivo'` y con estas columnas, en `propietarios` y `mascotas`:
 *
 * - `fusionado_en_id`: registro de la misma tabla que conserva la información.
 *   Usa `restrictOnDelete`: el registro destino no puede borrarse físicamente
 *   mientras otro apunte a él, para no perder la trazabilidad de la fusión.
 * - `fusionado_at`: momento en que se realizó la fusión.
 * - `fusionado_por`: usuario que ejecutó la fusión. Usa `nullOnDelete`, igual
 *   que `devoluciones.autorizado_por`: eliminar un usuario no debe bloquearse
 *   ni borrar el registro fusionado.
 *
 * Es aditiva: las columnas nuevas son anulables y no requieren backfill. En
 * MariaDB cada llave foránea crea su propio índice, que también sirve al
 * filtro `sinFusionar()` (`fusionado_en_id IS NULL`).
 */
return new class extends Migration
{
    /**
     * Tablas que reciben las columnas de fusión.
     *
     * @var list<string>
     */
    private const TABLAS = ['propietarios', 'mascotas'];

    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            Schema::table($tabla, function (Blueprint $table) use ($tabla): void {
                $table->foreignId('fusionado_en_id')->nullable()->constrained($tabla)->restrictOnDelete();
                $table->timestamp('fusionado_at')->nullable();
                $table->foreignId('fusionado_por')->nullable()->constrained('users')->nullOnDelete();
            });
        }
    }

    /**
     * Revierte la migración en orden inverso: las llaves foráneas se eliminan
     * antes que sus columnas (`dropConstrainedForeignId`).
     */
    public function down(): void
    {
        foreach (array_reverse(self::TABLAS) as $tabla) {
            Schema::table($tabla, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('fusionado_por');
                $table->dropColumn('fusionado_at');
                $table->dropConstrainedForeignId('fusionado_en_id');
            });
        }
    }
};
