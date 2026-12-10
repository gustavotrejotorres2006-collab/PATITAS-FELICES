<?php

namespace App\Models;

use Database\Factories\PagoEnLineaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class PagoEnLinea extends Model
{
    /** @use HasFactory<PagoEnLineaFactory> */
    use HasFactory;

    protected $table = 'pagos_en_linea';

    /**
     * Atributos que asigna el servicio de pagos después de validarlos.
     *
     * @var list<string>
     */
    protected $fillable = [
        'pagable_type',
        'pagable_id',
        'preference_id',
        'mp_payment_id',
        'external_reference',
        'estado_mp',
        'monto',
        'moneda',
        'idempotency_key',
        'payload_resumen',
        'aprobado_at',
        'reembolsado_at',
        'dominio_procesado_at',
    ];

    /**
     * Conversiones de atributos.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'monto' => 'integer',
            'payload_resumen' => 'array',
            'aprobado_at' => 'datetime',
            'reembolsado_at' => 'datetime',
            'dominio_procesado_at' => 'datetime',
        ];
    }

    /**
     * Pedido o anticipo que originó el pago.
     */
    public function pagable(): MorphTo
    {
        return $this->morphTo();
    }
}
