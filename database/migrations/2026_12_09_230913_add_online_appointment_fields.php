<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Ejecuta la migración. */
    public function up(): void
    {
        Schema::table('citas', function (Blueprint $table): void {
            $table->dateTime('retenida_hasta')->nullable();
            $table->index(['estado', 'retenida_hasta']);
        });

        Schema::table('ventas', function (Blueprint $table): void {
            $table->string('canal')->default('mostrador')->index();
        });
    }

    /** Revierte la migración. */
    public function down(): void
    {
        Schema::table('ventas', function (Blueprint $table): void {
            $table->dropIndex(['canal']);
            $table->dropColumn('canal');
        });

        Schema::table('citas', function (Blueprint $table): void {
            $table->dropIndex(['estado', 'retenida_hasta']);
            $table->dropColumn('retenida_hasta');
        });
    }
};
