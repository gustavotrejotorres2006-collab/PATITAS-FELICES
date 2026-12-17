<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Profesional extends Model
{
    /**
     * Aviso cuando la cuenta clínica no puede operar por falta de ficha profesional activa.
     */
    public const MENSAJE_SIN_FICHA_ACTIVA = 'Tu cuenta no tiene una ficha profesional activa. Pide al Administrador de la clínica que la cree o la reactive en la sección Profesionales.';

    protected $table = 'profesionales';

    protected $fillable = ['user_id', 'nombre', 'apellido', 'cedula_profesional', 'telefono', 'estado'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function especialidades(): BelongsToMany
    {
        return $this->belongsToMany(Especialidad::class, 'profesional_especialidad', 'profesional_id', 'especialidad_id');
    }

    public function horarios(): HasMany
    {
        return $this->hasMany(HorarioProfesional::class, 'profesional_id');
    }

    /**
     * Bloqueos de agenda propios del profesional (no incluye los cierres
     * generales de la clínica, cuyo `profesional_id` es nulo).
     */
    public function bloqueos(): HasMany
    {
        return $this->hasMany(BloqueoAgenda::class, 'profesional_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'profesional_id');
    }

    /**
     * Estado de la agenda del profesional para su presentación:
     *
     * - `inactivo`: el profesional no está activo y nunca admite citas.
     * - `con_horario`: activo y con al menos un horario activo; solo admite
     *   citas dentro de sus franjas.
     * - `libre`: activo y sin horarios activos; no tiene restricción de jornada.
     *
     * Para evitar consultas N+1 usa, en este orden, el atributo
     * `horarios_activos_count` (de `withCount`), la relación `horarios` ya
     * cargada y, como último recurso, una consulta `exists`.
     *
     * @return 'inactivo'|'con_horario'|'libre'
     */
    public function estadoAgenda(): string
    {
        if ($this->estado !== 'activo') {
            return 'inactivo';
        }

        return $this->hasActiveSchedules() ? 'con_horario' : 'libre';
    }

    /**
     * Etiqueta legible del estado de la agenda (véase `estadoAgenda()`).
     */
    public function etiquetaEstadoAgenda(): string
    {
        return match ($this->estadoAgenda()) {
            'inactivo' => 'Inactivo · No disponible',
            'con_horario' => 'Activo · Con horario',
            'libre' => 'Activo · Agenda libre (sin horarios)',
        };
    }

    /**
     * Indica si el profesional tiene al menos un horario activo.
     */
    private function hasActiveSchedules(): bool
    {
        if (array_key_exists('horarios_activos_count', $this->getAttributes())) {
            return (int) $this->getAttribute('horarios_activos_count') > 0;
        }

        if ($this->relationLoaded('horarios')) {
            return $this->horarios->contains(
                fn (HorarioProfesional $horario): bool => (bool) $horario->activo,
            );
        }

        return $this->horarios()->where('activo', true)->exists();
    }
}
