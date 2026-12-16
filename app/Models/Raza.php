<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * Raza del catálogo (`razas`), siempre de una especie.
 *
 * `tipo` distingue las razas puras, la opción «Mestizo» y la opción «Otra
 * raza», que habilita capturar el nombre en texto libre en `mascotas.raza`.
 */
class Raza extends Model
{
    public const TIPO_RAZA = 'raza';

    public const TIPO_MESTIZO = 'mestizo';

    public const TIPO_OTRA = 'otra';

    /**
     * @var list<string>
     */
    public const TIPOS = [self::TIPO_RAZA, self::TIPO_MESTIZO, self::TIPO_OTRA];

    protected $table = 'razas';

    protected $fillable = ['especie_id', 'nombre', 'tipo', 'orden', 'activo'];

    protected $casts = [
        'orden' => 'integer',
        'activo' => 'boolean',
    ];

    public function especie(): BelongsTo
    {
        return $this->belongsTo(Especie::class, 'especie_id');
    }

    public function mascotas(): HasMany
    {
        return $this->hasMany(Mascota::class, 'raza_id');
    }

    /**
     * Solo razas activas.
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
     * Indica si es la opción «Otra raza» (nombre capturado en texto libre).
     */
    public function esOtra(): bool
    {
        return $this->tipo === self::TIPO_OTRA;
    }

    /**
     * Normaliza un nombre de raza para compararlo sin mayúsculas, acentos ni
     * espacios sobrantes.
     */
    public static function normalizarNombre(?string $nombre): string
    {
        return Str::of((string) $nombre)->ascii()->lower()->squish()->toString();
    }

    /**
     * Identificador de la raza de la especie cuyo nombre corresponde al texto
     * indicado, o null si es texto libre o la especie no tiene esa raza.
     */
    public static function idPorNombre(?int $especieId, ?string $nombre): ?int
    {
        $buscado = self::normalizarNombre($nombre);

        if ($especieId === null || $buscado === '') {
            return null;
        }

        $raza = self::query()
            ->where('especie_id', $especieId)
            ->get(['id', 'nombre'])
            ->first(fn (Raza $raza): bool => self::normalizarNombre($raza->nombre) === $buscado);

        return $raza?->id;
    }
}
