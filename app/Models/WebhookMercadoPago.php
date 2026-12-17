<?php

namespace App\Models;

use Database\Factories\WebhookMercadoPagoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class WebhookMercadoPago extends Model
{
    /** @use HasFactory<WebhookMercadoPagoFactory> */
    use HasFactory;

    protected $table = 'webhooks_mercado_pago';

    /**
     * Atributos del evento recibido y su resultado de procesamiento.
     *
     * @var list<string>
     */
    protected $fillable = [
        'request_id',
        'tipo',
        'data_id',
        'firma_valida',
        'procesado_at',
        'resultado',
    ];

    /**
     * Conversiones de atributos.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'firma_valida' => 'boolean',
            'procesado_at' => 'datetime',
        ];
    }
}
