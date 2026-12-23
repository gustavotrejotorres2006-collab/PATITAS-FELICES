<?php

namespace App\Models;

use Database\Factories\PedidoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class Pedido extends Model
{
    /** @use HasFactory<PedidoFactory> */
    use HasFactory;

    public const ESTADO_PENDIENTE_PAGO = 'pendiente_pago';

    public const ESTADO_PAGADO = 'pagado';

    public const ESTADO_LISTO_PARA_RECOGER = 'listo_para_recoger';

    public const ESTADO_ENTREGADO = 'entregado';

    public const ESTADO_CANCELADO = 'cancelado';

    public const ESTADO_REEMBOLSADO = 'reembolsado';

    protected $fillable = [
        'folio',
        'user_id',
        'propietario_id',
        'estado',
        'total',
        'reservado_hasta',
        'venta_id',
        'entregado_por',
        'entregado_at',
        'cancelado_motivo',
    ];

    protected $attributes = [
        'estado' => self::ESTADO_PENDIENTE_PAGO,
    ];

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'reservado_hasta' => 'datetime',
            'entregado_at' => 'datetime',
        ];
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function propietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'propietario_id');
    }

    public function detalles(): HasMany
    {
        return $this->hasMany(PedidoDetalle::class, 'pedido_id');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_id');
    }

    public function entregadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entregado_por');
    }

    /**
     * Solicitudes de devolución posteriores a la entrega.
     */
    public function solicitudesDevolucion(): HasMany
    {
        return $this->hasMany(SolicitudDevolucionPedido::class, 'pedido_id');
    }

    public function pagoEnLinea(): MorphOne
    {
        return $this->morphOne(PagoEnLinea::class, 'pagable');
    }
}
