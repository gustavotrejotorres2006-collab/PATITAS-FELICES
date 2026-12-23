<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Solicitud de devolución de un pedido en línea ya entregado.
 *
 * - `pendiente`: aún no se confirma el reembolso en Mercado Pago. Bloquea otra
 *   devolución del mismo pedido.
 * - `acreditada`: el reembolso se confirmó y se registró la devolución.
 * - `rechazada`: no se reembolsó nada; se puede registrar otra.
 */
class SolicitudDevolucionPedido extends Model
{
    public const ESTADO_PENDIENTE = 'pendiente';

    public const ESTADO_ACREDITADA = 'acreditada';

    public const ESTADO_RECHAZADA = 'rechazada';

    protected $table = 'solicitudes_devolucion_pedido';

    protected $fillable = [
        'pedido_id',
        'devolucion_id',
        'clave',
        'estado',
        'monto',
        'motivo',
        'lineas',
        'usuario_id',
        'autorizado_por',
        'enviada_at',
        'resuelta_at',
    ];

    /**
     * Conversiones de atributos: `monto` en centavos y `lineas` como lista de
     * `{venta_detalle_id, milesimas, destino, monto}`.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'integer',
            'lineas' => 'array',
            'enviada_at' => 'datetime',
            'resuelta_at' => 'datetime',
        ];
    }

    public function estaPendiente(): bool
    {
        return $this->estado === self::ESTADO_PENDIENTE;
    }

    /**
     * Clave de idempotencia con la que se pide el reembolso a Mercado Pago.
     */
    public function claveIdempotencia(): string
    {
        return 'devolucion-'.$this->clave;
    }

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    public function devolucion(): BelongsTo
    {
        return $this->belongsTo(Devolucion::class, 'devolucion_id');
    }

    /**
     * Usuario que registró la solicitud.
     */
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'usuario_id');
    }

    /**
     * Administrador que autorizó la devolución.
     */
    public function autorizador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autorizado_por');
    }
}
