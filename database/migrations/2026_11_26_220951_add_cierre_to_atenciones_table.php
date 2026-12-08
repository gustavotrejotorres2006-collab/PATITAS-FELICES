<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registra el cierre de una atención clínica: cuándo se cerró y qué usuario la cerró.
 *
 * Es aditiva: ambas columnas son anulables, por lo que las atenciones existentes
 * (abiertas o cerradas antes de este cambio) no requieren backfill. `cerrada_por`
 * usa `nullOnDelete` para que eliminar un usuario no borre la atención.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('atenciones', function (Blueprint $table) {
            $table->dateTime('cerrada_at')->nullable();
            $table->foreignId('cerrada_por')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('atenciones', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cerrada_por');
            $table->dropColumn('cerrada_at');
        });
    }
};
