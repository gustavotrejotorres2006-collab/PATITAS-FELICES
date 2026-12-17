<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ejecuta la migración. */
    public function up(): void
    {
        Schema::create('anticipo_citas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->unique()->constrained('citas')->restrictOnDelete();
            $table->decimal('monto', 12, 2);
            $table->string('estado')->default('pendiente')->index();
            $table->foreignId('venta_aplicada_id')->nullable()->constrained('ventas')->nullOnDelete();
            $table->string('reembolso_idempotency_key', 64)->nullable()->unique();
            $table->timestamp('reembolso_solicitado_at')->nullable();
            $table->timestamps();
        });
    }

    /** Revierte la migración. */
    public function down(): void
    {
        Schema::dropIfExists('anticipo_citas');
    }
};
