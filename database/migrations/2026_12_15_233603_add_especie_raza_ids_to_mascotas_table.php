<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Vincula las mascotas con los catálogos de especies y razas.
 *
 * Es aditiva y conserva los datos: `mascotas.especie` y `mascotas.raza`
 * siguen existiendo (el resto de la aplicación los usa como texto) y las
 * nuevas claves foráneas son opcionales. Para no dejar ninguna mascota sin
 * especie, la migración crea en `especies` cada valor distinto que ya exista
 * en `mascotas.especie` y rellena `especie_id`. `raza_id` se rellena después,
 * cuando `catalogo-inicial:cargar` crea las razas y las empareja por nombre.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('mascotas', function (Blueprint $table): void {
            $table->foreignId('especie_id')->nullable()->after('especie')->constrained('especies')->restrictOnDelete();
            $table->foreignId('raza_id')->nullable()->after('raza')->constrained('razas')->nullOnDelete();
        });

        $especiesExistentes = DB::table('mascotas')
            ->whereNotNull('especie')
            ->distinct()
            ->pluck('especie')
            ->map(fn (string $especie): string => Str::lower(trim($especie)))
            ->filter()
            ->unique();

        foreach ($especiesExistentes as $clave) {
            $especieId = DB::table('especies')->where('clave', $clave)->value('id')
                ?? DB::table('especies')->insertGetId([
                    'clave' => $clave,
                    'nombre' => Str::ucfirst($clave),
                    'orden' => 0,
                    'activo' => true,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

            DB::table('mascotas')
                ->whereRaw('LOWER(TRIM(especie)) = ?', [$clave])
                ->update(['especie_id' => $especieId]);
        }
    }

    /**
     * Revierte la migración. Las filas de `especies` se eliminan junto con la
     * tabla al revertir la migración que la crea.
     */
    public function down(): void
    {
        Schema::table('mascotas', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('raza_id');
            $table->dropConstrainedForeignId('especie_id');
        });
    }
};
