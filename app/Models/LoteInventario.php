<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LoteInventario extends Model
{
    protected $table = 'lotes_inventario';

    protected $fillable = ['producto_id', 'compra_detalle_id', 'numero_lote', 'fecha_caducidad', 'cantidad_inicial', 'cantidad_disponible', 'costo_unitario', 'estado'];

    protected $casts = [
        'fecha_caducidad' => 'date',
        'cantidad_inicial' => 'decimal:3',
        'cantidad_disponible' => 'decimal:3',
        'costo_unitario' => 'decimal:4',
    ];

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'producto_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'lote_id');
    }

    /**
     * Limita la consulta a los lotes vigentes: disponibles y sin caducidad o
     * con caducidad igual o posterior a la fecha actual.
     *
     * La fecha se compara directamente con la cadena `Y-m-d` en lugar de usar
     * `whereDate()`: la columna es de tipo `date` y el cast la guarda como
     * `Y-m-d 00:00:00` en SQLite, por lo que `'2026-12-01 00:00:00' >= '2026-12-01'`
     * resulta verdadero igual que en un `DATE` de MariaDB. El resultado es
     * idéntico y la condición puede aprovechar el índice sobre la columna.
     * Es el mismo criterio que aplican las subconsultas SQL de
     * `InventarioService::lowStockProducts()` y `criticalVaccineProducts()`.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function vigente(Builder $query): void
    {
        $query
            ->where('estado', 'disponible')
            ->where(fn (Builder $query) => $query
                ->whereNull('fecha_caducidad')
                ->orWhere('fecha_caducidad', '>=', today()->toDateString()));
    }
}
