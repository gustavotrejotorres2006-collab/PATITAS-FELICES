<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origen del registro de la mascota (portal de propietarios).
 *
 * `mascotas.origen` indica quién dio de alta a la mascota: `clinica` (el
 * personal desde el portal interno) o `portal` (el propio cliente desde su
 * cuenta). Solo las de origen `portal` quedan pendientes de validar por el
 * personal. Sigue la convención de las columnas de estado del proyecto:
 * cadena con valor por defecto, validada en la aplicación
 * (`Mascota::ORIGENES`) en lugar de un ENUM de base de datos.
 *
 * Es aditiva: el valor por defecto `clinica` rellena las mascotas existentes,
 * todas capturadas por el personal.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('mascotas', function (Blueprint $table): void {
            $table->string('origen', 20)->default('clinica');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('mascotas', function (Blueprint $table): void {
            $table->dropColumn('origen');
        });
    }
};
