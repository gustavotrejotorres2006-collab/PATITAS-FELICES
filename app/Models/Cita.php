<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Cita extends Model
{
    /**
     * Minutos antes del inicio de la cita a partir de los cuales puede atenderse.
     */
    public const MINUTOS_ANTICIPACION_ATENCION = 15;

    /**
     * Estados con los que la cita ya no ocupa la agenda del profesional ni de
     * la mascota: su horario queda libre para otras citas o cirugías.
     *
     * @var list<string>
     */
    public const ESTADOS_SIN_OCUPACION = ['cancelada', 'no_asistio', 'expirada'];

    /**
     * Estados en los que la cita sigue abierta: puede confirmarse,
     * reprogramarse, cancelarse, marcarse como inasistencia o atenderse.
     *
     * @var list<string>
     */
    public const ESTADOS_ABIERTOS = ['pendiente', 'confirmada'];

    protected $table = 'citas';

    protected $fillable = ['folio', 'mascota_id', 'propietario_id', 'profesional_id', 'inicio', 'fin', 'retenida_hasta', 'estado', 'urgente', 'motivo', 'observaciones', 'creado_por', 'confirmado_por', 'confirmado_at'];

    protected $casts = [
        'inicio' => 'datetime',
        'fin' => 'datetime',
        'retenida_hasta' => 'datetime',
        'urgente' => 'boolean',
        'confirmado_at' => 'datetime',
    ];

    public function mascota(): BelongsTo
    {
        return $this->belongsTo(Mascota::class, 'mascota_id');
    }

    public function propietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'propietario_id');
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'profesional_id');
    }

    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'cita_servicios', 'cita_id', 'servicio_id')
            ->withPivot(['precio', 'duracion_minutos'])
            ->withTimestamps();
    }

    public function profesionales(): BelongsToMany
    {
        return $this->belongsToMany(Profesional::class, 'cita_profesionales', 'cita_id', 'profesional_id')
            ->withPivot(['responsable'])
            ->withTimestamps();
    }

    public function atenciones(): HasMany
    {
        return $this->hasMany(Atencion::class, 'cita_id');
    }

    public function anticipo(): HasOne
    {
        return $this->hasOne(AnticipoCita::class, 'cita_id');
    }

    /**
     * Limita la consulta a las citas que ocupan la agenda: excluye estados
     * terminales y retenciones de pago que ya vencieron.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ocupaAgenda(Builder $query): void
    {
        $query
            ->whereNotIn('citas.estado', self::ESTADOS_SIN_OCUPACION)
            ->where(function (Builder $query): void {
                $query->where('citas.estado', '!=', 'pendiente_pago')
                    ->orWhere('citas.retenida_hasta', '>', now());
            });
    }

    /**
     * Etiqueta legible del estado de la cita.
     */
    public function etiquetaEstado(): string
    {
        return match ($this->estado) {
            'pendiente' => 'Pendiente',
            'pendiente_pago' => 'Pendiente de pago',
            'confirmada' => 'Confirmada',
            'completada' => 'Completada',
            'cancelada' => 'Cancelada',
            'no_asistio' => 'No asistió',
            'expirada' => 'Expirada',
            default => ucfirst(str_replace('_', ' ', (string) $this->estado)),
        };
    }

    /**
     * Indica si la cita sigue abierta (`ESTADOS_ABIERTOS`).
     */
    public function estaAbierta(): bool
    {
        return in_array($this->estado, self::ESTADOS_ABIERTOS, true);
    }

    /**
     * Momento a partir del cual la cita puede atenderse: el inicio menos la
     * tolerancia de anticipación.
     */
    public function atendibleDesde(): CarbonInterface
    {
        return CarbonImmutable::instance($this->inicio)
            ->subMinutes(self::MINUTOS_ANTICIPACION_ATENCION);
    }

    /**
     * Indica si la cita puede atenderse en el momento dado (por defecto, ahora).
     */
    public function puedeAtenderse(?CarbonInterface $momento = null): bool
    {
        return ($momento ?? now())->gte($this->atendibleDesde());
    }
}
