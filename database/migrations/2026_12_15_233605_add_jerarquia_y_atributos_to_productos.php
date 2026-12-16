<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Jerarquía de categorías y atributos filtrables de los productos.
 *
 * - `categorias_productos` gana `parent_id` (dos niveles: categoría raíz y
 *   subcategoría), `slug` para URLs de filtro y `orden`. Las categorías
 *   existentes conservan su nombre y quedan como raíces hasta que el
 *   catálogo inicial las agrupe; su `slug` se rellena aquí.
 * - `marcas`: catálogo de marcas.
 * - `productos` gana `marca_id`, `contenido` (texto de la presentación de
 *   venta, p. ej. «4 kg»; distinto de `presentaciones_producto`, que
 *   convierte unidades de compra), `etapa_vida` y `tamano_mascota`
 *   (cadenas validadas en la aplicación con `Producto::ETAPAS_VIDA` y
 *   `Producto::TAMANOS_MASCOTA`, como las demás columnas de estado).
 * - `especie_producto`: especies de destino de cada producto.
 */
return new class extends Migration
{
    /**
     * Ejecuta la migración.
     */
    public function up(): void
    {
        Schema::table('categorias_productos', function (Blueprint $table): void {
            $table->foreignId('parent_id')->nullable()->after('id')->constrained('categorias_productos')->nullOnDelete();
            $table->string('slug')->nullable()->unique()->after('nombre');
            $table->unsignedSmallInteger('orden')->default(0)->after('slug');
        });

        $usados = [];

        foreach (DB::table('categorias_productos')->orderBy('id')->get(['id', 'nombre']) as $categoria) {
            $base = Str::slug($categoria->nombre) ?: 'categoria';
            $slug = $base;

            for ($sufijo = 2; in_array($slug, $usados, true); $sufijo++) {
                $slug = "{$base}-{$sufijo}";
            }

            $usados[] = $slug;
            DB::table('categorias_productos')->where('id', $categoria->id)->update(['slug' => $slug]);
        }

        Schema::create('marcas', function (Blueprint $table): void {
            $table->id();
            $table->string('nombre', 120)->unique();
            $table->string('slug', 140)->unique();
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::table('productos', function (Blueprint $table): void {
            $table->foreignId('marca_id')->nullable()->after('categoria_id')->constrained('marcas')->nullOnDelete();
            $table->string('contenido', 100)->nullable()->after('unidad_base');
            $table->string('etapa_vida', 20)->nullable()->index()->after('contenido');
            $table->string('tamano_mascota', 20)->nullable()->index()->after('etapa_vida');
        });

        Schema::create('especie_producto', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('producto_id')->constrained('productos')->cascadeOnDelete();
            $table->foreignId('especie_id')->constrained('especies')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['producto_id', 'especie_id']);
            $table->index('especie_id');
        });
    }

    /**
     * Revierte la migración.
     */
    public function down(): void
    {
        Schema::dropIfExists('especie_producto');

        Schema::table('productos', function (Blueprint $table): void {
            $table->dropIndex(['etapa_vida']);
            $table->dropIndex(['tamano_mascota']);
            $table->dropConstrainedForeignId('marca_id');
            $table->dropColumn(['contenido', 'etapa_vida', 'tamano_mascota']);
        });

        Schema::dropIfExists('marcas');

        Schema::table('categorias_productos', function (Blueprint $table): void {
            $table->dropUnique(['slug']);
            $table->dropConstrainedForeignId('parent_id');
            $table->dropColumn(['slug', 'orden']);
        });
    }
};
