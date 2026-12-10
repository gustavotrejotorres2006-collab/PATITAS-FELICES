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
        Schema::create('pagos_en_linea', function (Blueprint $table) {
            $table->id();
            $table->morphs('pagable');
            $table->string('preference_id')->nullable()->unique();
            $table->string('mp_payment_id')->nullable()->unique();
            $table->string('external_reference', 26)->unique();
            $table->string('estado_mp', 40)->default('pending');
            $table->unsignedBigInteger('monto')->comment('Importe en centavos.');
            $table->char('moneda', 3)->default('MXN');
            $table->string('idempotency_key', 36)->unique();
            $table->json('payload_resumen')->nullable();
            $table->timestamp('aprobado_at')->nullable();
            $table->timestamp('reembolsado_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('pagos_en_linea');
    }
};
