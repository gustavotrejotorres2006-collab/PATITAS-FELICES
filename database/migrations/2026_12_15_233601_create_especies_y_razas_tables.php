<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Catálogos de especies y razas de mascotas.
 *
 * `especies.clave` es el valor que ya se guarda en `mascotas.especie`
 * (minúsculas, sin acentos), de modo que el texto existente y el catálogo se
 * corresponden sin transformar datos. `razas.tipo` distingue las razas
 * puras (`raza`), la opción «Mestizo» (`mestizo`) y la opción «Otra raza»
 * (`otra`), que habilita la captura en texto libre. Los datos se cargan con
 * `catalogo-inicial:cargar`; esta migración solo crea la estructura.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::create('especies', function (Blueprint $table): void {
            $table->id();
            $table->string('clave', 40)->unique();
            $table->string('nombre', 100);
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('razas', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('especie_id')->constrained('especies')->restrictOnDelete();
            $table->string('nombre', 120);
            $table->string('tipo', 20)->default('raza');
            $table->unsignedSmallInteger('orden')->default(0);
            $table->boolean('activo')->default(true);
            $table->timestamps();

            $table->unique(['especie_id', 'nombre']);
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('razas');
        Schema::dropIfExists('especies');
    }
};
