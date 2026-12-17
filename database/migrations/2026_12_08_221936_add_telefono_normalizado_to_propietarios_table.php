<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Teléfono normalizado de los propietarios (fusión de duplicados, Etapa 7).
 *
 * - `propietarios.telefono_normalizado`: solo los dígitos del teléfono; los
 *   últimos 10 cuando hay más (descarta la lada internacional, p. ej. `+52`).
 *   NULL cuando el teléfono es nulo o tiene menos de 7 dígitos. Permite
 *   detectar propietarios duplicados aunque el teléfono se haya capturado
 *   con formatos distintos.
 * - Índice `propietarios_telefono_normalizado_index` para la búsqueda de
 *   duplicados por teléfono.
 *
 * El valor lo mantiene el mutator `Propietario::telefono()`. El backfill
 * recorre todos los registros, incluidos los eliminados lógicamente, con una
 * copia autocontenida de la normalización: la migración no debe depender del
 * modelo, que puede cambiar después.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración y rellena la columna de los registros existentes.
     */
    public function up(): void
    {
        Schema::table('propietarios', function (Blueprint $table): void {
            $table->string('telefono_normalizado', 10)->nullable();
            $table->index('telefono_normalizado', 'propietarios_telefono_normalizado_index');
        });

        DB::table('propietarios')
            ->select(['id', 'telefono'])
            ->orderBy('id')
            ->chunkById(500, function ($propietarios): void {
                foreach ($propietarios as $propietario) {
                    DB::table('propietarios')
                        ->where('id', $propietario->id)
                        ->update(['telefono_normalizado' => $this->normalizarTelefono($propietario->telefono)]);
                }
            });
    }

    /**
     * Revierte la migración: suelta el índice antes que la columna.
     */
    public function down(): void
    {
        Schema::table('propietarios', function (Blueprint $table): void {
            $table->dropIndex('propietarios_telefono_normalizado_index');
            $table->dropColumn('telefono_normalizado');
        });
    }

    /**
     * Conserva solo los dígitos del teléfono; devuelve NULL si quedan menos de
     * 7 y, si hay más de 10, los últimos 10.
     */
    private function normalizarTelefono(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono);

        if (strlen($digitos) < 7) {
            return null;
        }

        return substr($digitos, -10);
    }
};
