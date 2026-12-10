<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Seguimiento de devoluciones y reembolsos (Etapa 6, funcionalidad 6).
 *
 * - `venta_detalle_lotes.cantidad_devuelta`: cantidad ya devuelta de cada
 *   lote consumido por la venta (reingresada o enviada a merma). Impide
 *   devolver a un lote más de lo que la venta tomó de él.
 * - `reembolsos.caja_id`: caja desde la que se pagó el reembolso.
 *   `CajaService::calcularArqueo()` resta del efectivo esperado los
 *   reembolsos en efectivo de esa caja.
 * - `devoluciones.autorizado_por`: Administrador que autorizó la devolución
 *   (el mismo usuario cuando la registra un Administrador; otro cuando la
 *   Recepcionista la registra con la contraseña de un Administrador).
 *
 * Es aditiva: las columnas nuevas tienen valor por defecto o son anulables y
 * no requieren backfill (no hay devoluciones previas a esta migración).
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('venta_detalle_lotes', function (Blueprint $table): void {
            $table->decimal('cantidad_devuelta', 12, 3)->default(0);
        });

        Schema::table('reembolsos', function (Blueprint $table): void {
            $table->foreignId('caja_id')->nullable()->constrained('cajas')->restrictOnDelete();
        });

        Schema::table('devoluciones', function (Blueprint $table): void {
            $table->foreignId('autorizado_por')->nullable()->constrained('users')->nullOnDelete();
        });
    }

    /**
     * Revierte la migración: las llaves foráneas se eliminan antes que sus
     * columnas (`dropConstrainedForeignId`).
     */
    public function down(): void
    {
        Schema::table('devoluciones', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('autorizado_por');
        });

        Schema::table('reembolsos', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('caja_id');
        });

        Schema::table('venta_detalle_lotes', function (Blueprint $table): void {
            $table->dropColumn('cantidad_devuelta');
        });
    }
};
