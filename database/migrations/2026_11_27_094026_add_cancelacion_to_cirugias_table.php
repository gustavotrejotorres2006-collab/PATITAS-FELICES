<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registra la cancelación de una cirugía programada: cuándo se canceló, qué
 * usuario la canceló y el motivo.
 *
 * Es aditiva: las tres columnas son anulables, por lo que las cirugías
 * existentes no requieren backfill. `cancelada_por` usa `nullOnDelete` para
 * que eliminar un usuario no borre la cirugía.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('cirugias', function (Blueprint $table) {
            $table->dateTime('cancelada_at')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('users')->nullOnDelete();
            $table->text('motivo_cancelacion')->nullable();
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('cirugias', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cancelada_por');
            $table->dropColumn(['cancelada_at', 'motivo_cancelacion']);
        });
    }
};
