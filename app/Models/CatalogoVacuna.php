<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;

class CatalogoVacuna extends Model
{
    protected $table = 'catalogo_vacunas';

    protected $fillable = ['nombre', 'especie', 'descripcion', 'activo', 'producto_id', 'intervalo_refuerzo_dias'];

    protected $casts = [
        'activo' => 'boolean',
        'intervalo_refuerzo_dias' => 'integer',
    ];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    /**
     * Limita la consulta a las vacunas aplicables a la especie indicada: las
     * que no tienen especie (nula o vacía, válidas para todas) y las de esa
     * especie sin distinguir mayúsculas ni espacios.
     */
    #[Scope]
    protected function paraEspecie(Builder $query, ?string $especie): void
    {
        self::restringirAEspecie($query->getQuery(), $especie);
    }

    /**
     * Aplica la condición de especie de `paraEspecie()` a un query builder base.
     *
     * Es la única definición de la regla: la usan el scope y la validación
     * `Rule::exists()` de `AtencionController::store()`, cuyo callback recibe
     * un `Illuminate\Database\Query\Builder` y no admite scopes de Eloquent.
     * La especie de la mascota se guarda en minúsculas (`Mascota::ESPECIES`);
     * la del catálogo se normaliza con `LOWER(TRIM())` por si se capturó con
     * otro formato.
     */
    public static function restringirAEspecie(QueryBuilder $query, ?string $especie): void
    {
        $especie = mb_strtolower(trim((string) $especie));

        $query->where(function (QueryBuilder $query) use ($especie): void {
            $query->whereNull('catalogo_vacunas.especie')
                ->orWhere('catalogo_vacunas.especie', '');

            if ($especie !== '') {
                $query->orWhereRaw('LOWER(TRIM(catalogo_vacunas.especie)) = ?', [$especie]);
            }
        });
    }
}
