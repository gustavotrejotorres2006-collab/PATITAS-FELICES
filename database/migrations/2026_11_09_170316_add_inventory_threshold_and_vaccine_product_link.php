<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('productos', function (Blueprint $table) {
            $table->decimal('stock_optimo', 12, 3)->nullable();
        });

        Schema::table('catalogo_vacunas', function (Blueprint $table) {
            $table->foreignId('producto_id')
                ->nullable()
                ->unique()
                ->constrained('productos')
                ->nullOnDelete();
        });
    }

    /**
     * Revierte la migración.
     *
     * El orden es obligatorio: en MariaDB/InnoDB la llave foránea de `producto_id`
     * se apoya en el índice único `catalogo_vacunas_producto_id_unique` (no crea un
     * índice implícito propio), por lo que eliminar el índice antes que la llave
     * foránea provoca el error 1553. Se suelta primero la llave foránea, después el
     * índice único y por último la columna; en SQLite el mismo orden también es válido.
     */
    public function down(): void
    {
        Schema::table('catalogo_vacunas', function (Blueprint $table) {
            $table->dropForeign(['producto_id']);
            $table->dropUnique('catalogo_vacunas_producto_id_unique');
            $table->dropColumn('producto_id');
        });

        Schema::table('productos', function (Blueprint $table) {
            $table->dropColumn('stock_optimo');
        });
    }
};
