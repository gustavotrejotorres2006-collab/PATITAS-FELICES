<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Crea las solicitudes de devolución de pedidos en línea ya entregados.
     *
     * Guardan lo solicitado antes de pedir el reembolso a Mercado Pago; la
     * devolución contable y el inventario solo se registran al confirmarse.
     * La tabla es nueva y no modifica registros existentes.
     */
    public function up(): void
    {
        Schema::create('solicitudes_devolucion_pedido', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('pedido_id')->constrained('pedidos')->restrictOnDelete();
            $table->foreignId('devolucion_id')->nullable()->constrained('devoluciones')->nullOnDelete();
            $table->uuid('clave')->unique();
            $table->string('estado', 20)->default('pendiente');
            $table->unsignedBigInteger('monto');
            $table->string('motivo', 500);
            $table->json('lineas');
            $table->foreignId('usuario_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('autorizado_por')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('enviada_at')->nullable();
            $table->dateTime('resuelta_at')->nullable();
            $table->timestamps();

            $table->index(['pedido_id', 'estado']);
        });
    }

    /**
     * Elimina la tabla de solicitudes.
     */
    public function down(): void
    {
        Schema::dropIfExists('solicitudes_devolucion_pedido');
    }
};
