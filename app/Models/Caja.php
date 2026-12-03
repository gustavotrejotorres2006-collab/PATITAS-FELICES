<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Caja extends Model
{
    protected $table = 'cajas';

    /**
     * Atributos asignables en masa. `estado`, `monto_esperado`,
     * `monto_contado` y `diferencia` se excluyen a propósito: los asigna solo
     * `CajaService` con `forceFill` al abrir y al cerrar el turno, para que
     * ninguna asignación masiva pueda cerrar una caja ni alterar su arqueo.
     *
     * @var list<string>
     */
    protected $fillable = ['usuario_id', 'abierta_at', 'monto_inicial', 'cerrada_at', 'observaciones_cierre'];

    protected $casts = [
        'usuario_id' => 'integer',
        'abierta_at' => 'datetime',
        'cerrada_at' => 'datetime',
        'monto_inicial' => 'decimal:2',
        'monto_esperado' => 'decimal:2',
        'monto_contado' => 'decimal:2',
        'diferencia' => 'decimal:2',
    ];

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    public function movimientos(): HasMany
    {
        return $this->hasMany(MovimientoCaja::class, 'caja_id');
    }
}
