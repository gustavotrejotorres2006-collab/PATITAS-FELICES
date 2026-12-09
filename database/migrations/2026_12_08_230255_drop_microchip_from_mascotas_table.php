<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Elimina el campo `mascotas.microchip` y su índice único.
 *
 * La migración `2026_10_26_000003_create_owners_pets_and_relations` creó la
 * columna `microchip` (nullable) con el índice único `mascotas_microchip_unique`.
 * El campo deja de usarse en la aplicación, por lo que se retiran ambos.
 *
 * SQLite no permite soltar una columna indexada, así que el índice se elimina
 * antes que la columna y en una operación aparte. Cada paso comprueba antes si
 * el índice o la columna existen, de modo que la migración es idempotente en
 * ambos sentidos. `down()` recrea la columna vacía con su índice único (después
 * de `color` en MariaDB); los valores eliminados no se recuperan.
 */
return new class extends Migration
{
    /**
     * Nombre del índice único del microchip.
     */
    private const INDICE = 'mascotas_microchip_unique';

    /**
     * Suelta el índice único y después la columna.
     */
    public function up(): void
    {
        if (Schema::hasIndex('mascotas', self::INDICE)) {
            Schema::table('mascotas', function (Blueprint $table): void {
                $table->dropUnique(self::INDICE);
            });
        }

        if (Schema::hasColumn('mascotas', 'microchip')) {
            Schema::table('mascotas', function (Blueprint $table): void {
                $table->dropColumn('microchip');
            });
        }
    }

    /**
     * Recrea la columna y su índice único si no existen.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('mascotas', 'microchip')) {
            Schema::table('mascotas', function (Blueprint $table): void {
                $table->string('microchip')->nullable()->after('color');
            });
        }

        if (! Schema::hasIndex('mascotas', self::INDICE)) {
            Schema::table('mascotas', function (Blueprint $table): void {
                $table->unique('microchip', self::INDICE);
            });
        }
    }
};
