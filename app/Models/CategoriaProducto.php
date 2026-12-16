<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Categoría de producto en dos niveles: raíz (`parent_id` nulo) y
 * subcategoría. Los productos se asignan a la subcategoría.
 */
class CategoriaProducto extends Model
{
    protected $table = 'categorias_productos';

    protected $fillable = ['parent_id', 'nombre', 'slug', 'orden', 'activo'];

    protected $casts = [
        'orden' => 'integer',
        'activo' => 'boolean',
    ];

    /**
     * Genera un `slug` único a partir del nombre cuando no se indica.
     */
    protected static function booted(): void
    {
        static::saving(function (CategoriaProducto $categoria): void {
            if (filled($categoria->slug)) {
                return;
            }

            $base = Str::slug((string) $categoria->nombre) ?: 'categoria';
            $slug = $base;

            for ($sufijo = 2; static::query()->where('slug', $slug)->whereKeyNot($categoria->getKey())->exists(); $sufijo++) {
                $slug = "{$base}-{$sufijo}";
            }

            $categoria->slug = $slug;
        });
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'categoria_id');
    }

    public function padre(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function subcategorias(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('orden')->orderBy('nombre');
    }

    /**
     * Solo categorías raíz.
     */
    #[Scope]
    protected function raices(Builder $query): void
    {
        $query->whereNull('parent_id');
    }
}
