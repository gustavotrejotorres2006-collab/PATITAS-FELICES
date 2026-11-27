<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CategoriaServicio extends Model
{
    protected $table = 'categorias_servicio';

    protected $fillable = ['nombre', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function servicios(): HasMany
    {
        return $this->hasMany(Servicio::class, 'categoria_id');
    }

    /**
     * Indica si un nombre de categoría corresponde a una categoría quirúrgica.
     *
     * Regla única de la aplicación: el nombre, en minúsculas y sin acentos,
     * contiene «cirug» (p. ej. «Cirugía», «Cirugías menores»). Los servicios
     * de una categoría quirúrgica se programan en quirófano, no en la agenda.
     */
    public static function nombreEsQuirurgico(string $nombre): bool
    {
        return Str::contains(Str::ascii(Str::lower($nombre)), 'cirug');
    }

    /**
     * Indica si esta categoría es quirúrgica según `nombreEsQuirurgico()`.
     */
    public function esQuirurgica(): bool
    {
        return self::nombreEsQuirurgico((string) $this->nombre);
    }
}
