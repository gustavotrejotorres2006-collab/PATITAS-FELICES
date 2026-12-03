<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Crea la bitácora auditada de vinculaciones entre un propietario provisional
 * (registrado en recepción) y una cuenta de usuario.
 *
 * Vincular consiste en asignar `propietarios.user_id`; revertir, en volverlo a NULL.
 * Esta tabla solo registra quién lo solicitó, cómo se verificó y quién lo revirtió.
 * Es aditiva: no modifica tablas existentes ni requiere backfill.
 *
 * Todas las llaves foráneas usan `restrictOnDelete` para que el historial de
 * auditoría no pueda perderse al eliminar un propietario o un usuario.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::create('vinculaciones_propietario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('propietario_id')->constrained('propietarios')->restrictOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('estado', 20)->default('pendiente');
            $table->string('metodo_verificacion', 30);
            $table->text('evidencia')->nullable();
            $table->foreignId('solicitada_por')->constrained('users')->restrictOnDelete();
            $table->foreignId('verificada_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('vinculada_at')->nullable();
            $table->foreignId('revertida_por')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('revertida_at')->nullable();
            $table->text('motivo_reversion')->nullable();
            $table->json('snapshot')->nullable();
            $table->timestamps();

            $table->index(['propietario_id', 'estado'], 'vinc_prop_propietario_estado_index');
            $table->index(['user_id', 'estado'], 'vinc_prop_user_estado_index');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('vinculaciones_propietario');
    }
};
