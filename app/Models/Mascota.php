<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Mascota extends Model
{
    use SoftDeletes;

    /**
     * Especies que se pueden registrar para una mascota.
     *
     * @var list<string>
     */
    public const ESPECIES = ['perro', 'gato', 'ave', 'conejo', 'reptil', 'otro'];

    /**
     * Valores admitidos para el sexo de una mascota.
     *
     * @var list<string>
     */
    public const SEXOS = ['macho', 'hembra', 'no_especificado'];

    protected $table = 'mascotas';

    protected $fillable = [
        'codigo',
        'nombre',
        'especie',
        'raza',
        'sexo',
        'fecha_nacimiento',
        'color',
        'microchip',
        'esterilizado',
        'foto_path',
        'observaciones',
        'estado',
        'validado_por',
        'validado_at',
    ];

    protected $casts = [
        'esterilizado' => 'boolean',
        'fecha_nacimiento' => 'date',
        'validado_at' => 'datetime',
        'deleted_at' => 'datetime',
    ];

    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validado_por');
    }

    public function propietarios(): BelongsToMany
    {
        return $this->belongsToMany(Propietario::class, 'mascota_propietario', 'mascota_id', 'propietario_id')
            ->withPivot(['es_principal', 'fecha_inicio', 'fecha_fin', 'estado'])
            ->withTimestamps();
    }

    public function permisos(): HasMany
    {
        return $this->hasMany(PermisoMascota::class, 'mascota_id');
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'mascota_id');
    }

    public function atenciones(): HasMany
    {
        return $this->hasMany(Atencion::class, 'mascota_id');
    }

    /**
     * Limita la consulta a las mascotas activas (sin eliminación lógica) que
     * mantienen un vínculo activo con el propietario indicado.
     */
    #[Scope]
    protected function activaDePropietario(Builder $query, int $propietarioId): void
    {
        $query->where('mascotas.estado', 'activo')
            ->whereHas('propietarios', function (Builder $query) use ($propietarioId): void {
                $query->whereKey($propietarioId)
                    ->where('mascota_propietario.estado', 'activo');
            });
    }
}
