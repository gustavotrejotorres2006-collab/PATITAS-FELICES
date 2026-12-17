<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Marca de producto (`marcas`), filtrable en la tienda por `slug`.
 */
class Marca extends Model
{
    protected $table = 'marcas';

    protected $fillable = ['nombre', 'slug', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    /**
     * Genera el `slug` a partir del nombre cuando no se indica.
     */
    protected static function booted(): void
    {
        static::saving(function (Marca $marca): void {
            if (blank($marca->slug)) {
                $marca->slug = Str::slug((string) $marca->nombre);
            }
        });
    }

    public function productos(): HasMany
    {
        return $this->hasMany(Producto::class, 'marca_id');
    }

    /**
     * Solo marcas activas.
     */
    #[Scope]
    protected function activas(Builder $query): void
    {
        $query->where('activo', true);
    }
}
