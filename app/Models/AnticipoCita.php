<?php

namespace App\Models;

use Database\Factories\AnticipoCitaFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphOne;

class AnticipoCita extends Model
{
    /** @use HasFactory<AnticipoCitaFactory> */
    use HasFactory;

    protected $table = 'anticipo_citas';

    protected $fillable = [
        'cita_id',
        'monto',
        'estado',
        'venta_aplicada_id',
        'reembolso_idempotency_key',
        'reembolso_solicitado_at',
    ];

    protected function casts(): array
    {
        return [
            'monto' => 'decimal:2',
            'reembolso_solicitado_at' => 'datetime',
        ];
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_id');
    }

    public function ventaAplicada(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'venta_aplicada_id');
    }

    public function pagoEnLinea(): MorphOne
    {
        return $this->morphOne(PagoEnLinea::class, 'pagable');
    }
}
