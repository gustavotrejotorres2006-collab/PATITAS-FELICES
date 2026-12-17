<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Especie de mascota del catálogo (`especies`).
 *
 * `clave` es el valor que se guarda en `mascotas.especie` (minúsculas, sin
 * acentos); `nombre` es el texto para mostrar.
 */
class Especie extends Model
{
    protected $table = 'especies';

    protected $fillable = ['clave', 'nombre', 'orden', 'activo'];

    protected $casts = [
        'orden' => 'integer',
        'activo' => 'boolean',
    ];

    public function razas(): HasMany
    {
        return $this->hasMany(Raza::class, 'especie_id');
    }

    public function mascotas(): HasMany
    {
        return $this->hasMany(Mascota::class, 'especie_id');
    }

    public function productos(): BelongsToMany
    {
        return $this->belongsToMany(Producto::class, 'especie_producto', 'especie_id', 'producto_id')->withTimestamps();
    }

    /**
     * Solo especies activas.
     */
    #[Scope]
    protected function activas(Builder $query): void
    {
        $query->where('activo', true);
    }

    /**
     * Orden de presentación: `orden` y después nombre.
     */
    #[Scope]
    protected function ordenadas(Builder $query): void
    {
        $query->orderBy('orden')->orderBy('nombre');
    }

    /**
     * Normaliza un texto de especie al formato de `clave`.
     */
    public static function normalizarClave(?string $especie): string
    {
        return Str::lower(trim((string) $especie));
    }

    /**
     * Identificador de la especie cuya clave corresponde al texto indicado,
     * o null si no está en el catálogo.
     */
    public static function idPorClave(?string $especie): ?int
    {
        $clave = self::normalizarClave($especie);

        if ($clave === '') {
            return null;
        }

        $id = self::query()->where('clave', $clave)->value('id');

        return $id === null ? null : (int) $id;
    }
}
