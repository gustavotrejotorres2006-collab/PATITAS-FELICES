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

    /**
     * Indica si Mercado Pago ya aprobó el cobro (estado confirmado en el servidor).
     */
    public function estaAprobado(): bool
    {
        return $this->estado_mp === 'approved' && $this->aprobado_at !== null;
    }

    /**
     * Datos del recibo mostrado al cliente tras un pago aprobado.
     *
     * @return array{monto: string, transaccion: string, fecha: string, metodo: string}
     */
    public function datosRecibo(): array
    {
        $tipo = $this->payload_resumen['payment_type_id'] ?? null;
        $metodo = $this->payload_resumen['payment_method_id'] ?? null;

        return [
            'monto' => '$'.number_format($this->monto / 100, 2).' '.$this->moneda,
            'transaccion' => (string) ($this->mp_payment_id ?? '—'),
            'fecha' => $this->aprobado_at?->format('d/m/Y H:i') ?? '—',
            'metodo' => match (true) {
                $tipo === 'credit_card' => 'Tarjeta de crédito',
                $tipo === 'debit_card' => 'Tarjeta de débito',
                $tipo === 'account_money' || $metodo === 'account_money' => 'Dinero en cuenta de Mercado Pago',
                $tipo === 'ticket' || $tipo === 'atm' => 'Pago en efectivo',
                $tipo === 'bank_transfer' => 'Transferencia bancaria',
                default => 'Mercado Pago',
            },
        ];
    }
}
