<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('datos_ejemplo_cargas', function (Blueprint $table): void {
            $table->id();
            $table->string('clave')->unique();
            $table->timestamps();
        });

        Schema::create('datos_ejemplo_registros', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('datos_ejemplo_carga_id')->constrained('datos_ejemplo_cargas')->cascadeOnDelete();
            $table->string('tabla', 64);
            $table->unsignedBigInteger('registro_id');
            $table->timestamps();
            $table->unique(['datos_ejemplo_carga_id', 'tabla', 'registro_id'], 'datos_ejemplo_registro_unico');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('datos_ejemplo_registros');
        Schema::dropIfExists('datos_ejemplo_cargas');
    }
};
