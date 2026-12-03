<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

class Atencion extends Model
{
    protected $table = 'atenciones';

    protected $fillable = ['folio', 'cita_id', 'mascota_id', 'propietario_id', 'profesional_id', 'creado_por', 'fecha_atencion', 'estado', 'motivo', 'hospitalizacion_recomendada', 'cerrada_at', 'cerrada_por'];

    protected $casts = [
        'fecha_atencion' => 'datetime',
        'hospitalizacion_recomendada' => 'boolean',
        'cerrada_at' => 'datetime',
    ];

    /**
     * Relaciones que forman el historial clínico de la atención.
     *
     * Si alguna tiene registros, la atención no puede eliminarse (ver `booted()`).
     *
     * @var list<string>
     */
    public const RELACIONES_HISTORIAL = [
        'signosVitales',
        'notas',
        'diagnosticos',
        'cirugias',
        'hospitalizaciones',
        'vacunaciones',
        'desparasitaciones',
        'antecedentesClinicos',
        'seguimientos',
        'alergias',
    ];

    /**
     * Impide eliminar una atención que conserve historial clínico.
     *
     * Complementa las llaves foráneas `restrictOnDelete` de la base de datos
     * (migraciones `restrict_delete_on_clinical_record_foreign_keys` y, para las
     * alergias, `add_cartilla_columns_to_catalogo_vacunas_and_alergias`) y cubre además
     * vacunaciones, desparasitaciones, antecedentes y seguimientos, cuya llave usa
     * `nullOnDelete` y perderían en silencio su vínculo con la atención.
     *
     * Solo actúa sobre `$atencion->delete()`: un borrado masivo por query builder no
     * dispara eventos de modelo y queda protegido únicamente por las llaves foráneas.
     */
    protected static function booted(): void
    {
        static::deleting(function (Atencion $atencion): void {
            if ($atencion->tieneHistorialClinico()) {
                throw new LogicException("La atención {$atencion->folio} tiene historial clínico y no puede eliminarse.");
            }
        });
    }

    /**
     * Indica si la atención tiene algún registro de historial clínico asociado.
     */
    public function tieneHistorialClinico(): bool
    {
        foreach (self::RELACIONES_HISTORIAL as $relacion) {
            if ($this->{$relacion}()->exists()) {
                return true;
            }
        }

        return false;
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'cita_id');
    }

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

    /**
     * Usuario que cerró la atención (nulo mientras siga abierta).
     */
    public function cerradaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cerrada_por');
    }

    public function signosVitales(): HasMany
    {
        return $this->hasMany(SignosVitales::class, 'atencion_id');
    }

    public function notas(): HasMany
    {
        return $this->hasMany(NotaClinica::class, 'atencion_id');
    }

    public function diagnosticos(): HasMany
    {
        return $this->hasMany(AtencionDiagnostico::class, 'atencion_id');
    }

    public function vacunaciones(): HasMany
    {
        return $this->hasMany(Vacunacion::class, 'atencion_id');
    }

    public function cirugias(): HasMany
    {
        return $this->hasMany(Cirugia::class, 'atencion_id');
    }

    public function hospitalizaciones(): HasMany
    {
        return $this->hasMany(Hospitalizacion::class, 'atencion_id');
    }

    /**
     * Desparasitaciones aplicadas durante la atención.
     */
    public function desparasitaciones(): HasMany
    {
        return $this->hasMany(Desparasitacion::class, 'atencion_id');
    }

    /**
     * Antecedentes clínicos registrados durante la atención.
     */
    public function antecedentesClinicos(): HasMany
    {
        return $this->hasMany(AntecedenteClinico::class, 'atencion_id');
    }

    /**
     * Seguimientos programados a partir de la atención.
     */
    public function seguimientos(): HasMany
    {
        return $this->hasMany(Seguimiento::class, 'atencion_id');
    }

    /**
     * Alergias registradas durante la atención.
     */
    public function alergias(): HasMany
    {
        return $this->hasMany(Alergia::class, 'atencion_id');
    }
}
