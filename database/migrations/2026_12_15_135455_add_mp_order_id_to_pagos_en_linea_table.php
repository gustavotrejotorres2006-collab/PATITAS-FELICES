<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Agrega el identificador de la orden de la API de Orders de Mercado Pago.
     *
     * Los pagos creados con la API de Preferences conservan `preference_id` y
     * dejan esta columna en NULL; no se modifica ningún registro existente.
     */
    public function up(): void
    {
        Schema::table('pagos_en_linea', function (Blueprint $table): void {
            $table->string('mp_order_id', 64)->nullable()->unique()->after('preference_id');
        });
    }

    /**
     * Elimina la columna del identificador de orden.
     */
    public function down(): void
    {
        Schema::table('pagos_en_linea', function (Blueprint $table): void {
            $table->dropUnique(['mp_order_id']);
            $table->dropColumn('mp_order_id');
        });
    }
};
