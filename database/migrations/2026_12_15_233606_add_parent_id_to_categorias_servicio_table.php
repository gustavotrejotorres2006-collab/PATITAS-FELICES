<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Agrupación de las categorías de servicio en dos niveles.
 *
 * `parent_id` permite agrupar las categorías actuales (p. ej. «Vacunación» y
 * «Desparasitación» dentro de «Medicina preventiva»). Los servicios siguen
 * apuntando a su categoría actual; las existentes quedan como raíces hasta
 * que el catálogo inicial las agrupe.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('categorias_servicio', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('categorias_servicio')->nullOnDelete();
            $table->unsignedSmallInteger('orden')->default(0)->after('nombre');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('categorias_servicio', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn('orden');
        });
    }
};
