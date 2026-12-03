<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Vacunacion extends Model
{
    /**
     * Días de anticipación con los que la cartilla marca un refuerzo como próximo.
     */
    public const DIAS_AVISO_REFUERZO = 30;

    protected $table = 'vacunaciones';

    protected $fillable = ['mascota_id', 'vacuna_id', 'atencion_id', 'fecha_aplicacion', 'proxima_fecha', 'lote', 'dosis', 'unidad_dosis', 'aplicada_por', 'observaciones'];

    protected $casts = [
        'fecha_aplicacion' => 'date',
        'proxima_fecha' => 'date',
        'dosis' => 'decimal:2',
    ];

    public function mascota(): BelongsTo
    {
        return $this->belongsTo(Mascota::class, 'mascota_id');
    }

    public function vacuna(): BelongsTo
    {
        return $this->belongsTo(CatalogoVacuna::class, 'vacuna_id');
    }

    /**
     * Estado del refuerzo respecto a `$hoy` (hoy por omisión):
     * `vencido` si la próxima fecha ya pasó, `proximo` si llega dentro de
     * `DIAS_AVISO_REFUERZO` días (incluido hoy), `vigente` si es posterior y
     * nulo si la vacunación no tiene próxima fecha.
     */
    public function estadoRefuerzo(?CarbonInterface $hoy = null): ?string
    {
        if ($this->proxima_fecha === null) {
            return null;
        }

        $hoy = ($hoy ?? today())->copy()->startOfDay();

        return match (true) {
            $this->proxima_fecha->lt($hoy) => 'vencido',
            $this->proxima_fecha->lte($hoy->copy()->addDays(self::DIAS_AVISO_REFUERZO)) => 'proximo',
            default => 'vigente',
        };
    }
}
