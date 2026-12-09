<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Columnas del inicio de sesión con Google del portal de propietarios.
 *
 * - `users.google_id`: identificador (`sub`) de la cuenta de Google vinculada;
 *   único y anulable (las cuentas del personal no lo usan).
 * - `users.avatar_url`: URL de la foto de perfil que entrega Google (hasta
 *   2048 caracteres).
 *
 * Es aditiva: ambas columnas son anulables y no requieren backfill. SQLite no
 * permite soltar una columna indexada, así que `down()` elimina el índice
 * único antes que las columnas y en una operación aparte.
 */
return new class extends Migration
{
    /**
     * Nombre del índice único de `google_id`.
     */
    private const INDICE = 'users_google_id_unique';

    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('google_id')->nullable();
            $table->string('avatar_url', 2048)->nullable();
            $table->unique('google_id', self::INDICE);
        });
    }

    /**
     * Revierte la migración: suelta el índice único y después las columnas.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(self::INDICE);
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['google_id', 'avatar_url']);
        });
    }
};
