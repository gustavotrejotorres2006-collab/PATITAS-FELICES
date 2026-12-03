<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Alergia de una mascota, registrada por un veterinario durante una atención.
 *
 * `atencion_id` y `registrada_por` no son asignables en masa: los fija
 * `ClinicaService::registrarAlergia()` a partir de la atención bloqueada y
 * del usuario autenticado, nunca desde la solicitud.
 */
class Alergia extends Model
{
    /**
     * Severidades admitidas para una alergia.
     *
     * @var list<string>
     */
    public const SEVERIDADES = ['leve', 'moderada', 'grave'];

    protected $table = 'alergias';

    protected $fillable = ['mascota_id', 'sustancia', 'reaccion', 'severidad', 'observaciones', 'activa'];

    protected $casts = [
        'activa' => 'boolean',
    ];

    public function mascota(): BelongsTo
    {
        return $this->belongsTo(Mascota::class, 'mascota_id');
    }

    /**
     * Atención en la que se registró la alergia (nula en registros previos a P-20).
     */
    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class, 'atencion_id');
    }

    /**
     * Usuario que registró la alergia.
     */
    public function registradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrada_por');
    }
}
