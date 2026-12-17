<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::create('webhooks_mercado_pago', function (Blueprint $table) {
            $table->id();
            $table->string('request_id', 255)->unique();
            $table->string('tipo', 100);
            $table->string('data_id', 100)->nullable()->index();
            $table->boolean('firma_valida')->default(false);
            $table->timestamp('procesado_at')->nullable();
            $table->string('resultado', 100)->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('webhooks_mercado_pago');
    }
};
