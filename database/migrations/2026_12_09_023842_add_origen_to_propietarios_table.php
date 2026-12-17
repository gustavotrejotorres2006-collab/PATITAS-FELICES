<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origen de la ficha del propietario (portal de propietarios).
 *
 * `propietarios.origen` indica quién dio de alta la ficha: `clinica` (el
 * personal desde el portal interno) o `portal` (el propio cliente al
 * registrarse con su cuenta). Sigue la convención de las columnas de estado
 * del proyecto: cadena con valor por defecto, validada en la aplicación
 * (`Propietario::ORIGENES`) en lugar de un ENUM de base de datos.
 *
 * Es aditiva: el valor por defecto `clinica` rellena las fichas existentes,
 * todas capturadas por el personal.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('propietarios', function (Blueprint $table): void {
            $table->string('origen', 20)->default('clinica');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::table('propietarios', function (Blueprint $table): void {
            $table->dropColumn('origen');
        });
    }
};
