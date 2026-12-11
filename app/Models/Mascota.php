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

    /**
     * Máximo de vacunaciones que muestra la cartilla (las más recientes).
     */
    public const LIMITE_CARTILLA = 50;

    /**
     * Origen de la mascota: registrada por el personal de la clínica.
     */
    public const ORIGEN_CLINICA = 'clinica';

    /**
     * Origen de la mascota: registrada por el cliente desde el portal de propietarios.
     */
    public const ORIGEN_PORTAL = 'portal';

    /**
     * Valores válidos de la columna `origen`.
     *
     * @var list<string>
     */
    public const ORIGENES = [self::ORIGEN_CLINICA, self::ORIGEN_PORTAL];

    protected $table = 'mascotas';

    /**
     * Valores por defecto de los atributos, iguales a los de la base de datos
     * para que el modelo recién creado los refleje sin recargarse.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'origen' => self::ORIGEN_CLINICA,
    ];

    /**
     * Atributos asignables masivamente. `validado_por` y `validado_at` no lo
     * son (defensa en profundidad): la validación de una mascota registrada
     * desde el portal solo la escribe el personal con `forceFill()`.
     * `origen` tampoco es asignable: vale `clinica` por defecto y solo el alta
     * desde el portal de propietarios lo fija explícitamente (`forceFill()`)
     * a `portal`, de modo que un formulario no pueda falsearlo.
     *
     * @var list<string>
     */
    protected $fillable = [
        'codigo',
        'nombre',
        'especie',
        'raza',
        'sexo',
        'fecha_nacimiento',
        'color',
        'esterilizado',
        'foto_path',
        'observaciones',
        'estado',
    ];

    /**
     * Conversiones de atributos. Las columnas de fusión (`fusionado_en_id`,
     * `fusionado_at`, `fusionado_por`) no son asignables masivamente: solo las
     * escribe el servicio de fusión con `forceFill()`.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'esterilizado' => 'boolean',
        'fecha_nacimiento' => 'date',
        'validado_at' => 'datetime',
        'deleted_at' => 'datetime',
        'fusionado_at' => 'datetime',
    ];

    public function validador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'validado_por');
    }

    /**
     * Mascota que conserva la información cuando esta fue fusionada en ella.
     */
    public function fusionadoEn(): BelongsTo
    {
        return $this->belongsTo(Mascota::class, 'fusionado_en_id');
    }

    /**
     * Usuario que ejecutó la fusión de esta mascota.
     */
    public function fusionadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fusionado_por');
    }

    /**
     * Indica si esta mascota es un duplicado ya fusionado en otra.
     */
    public function estaFusionada(): bool
    {
        return $this->fusionado_en_id !== null;
    }

    /**
     * Indica si la mascota la registró el cliente desde su portal y el
     * personal aún no la valida. Las registradas por la clínica nunca quedan
     * pendientes, aunque `validado_at` sea nulo.
     */
    public function estaPendienteDeValidar(): bool
    {
        return $this->origen === self::ORIGEN_PORTAL && $this->validado_at === null;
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
     * Vacunaciones aplicadas a la mascota (cartilla de vacunación).
     */
    public function vacunaciones(): HasMany
    {
        return $this->hasMany(Vacunacion::class, 'mascota_id');
    }

    /**
     * Desparasitaciones aplicadas a la mascota.
     */
    public function desparasitaciones(): HasMany
    {
        return $this->hasMany(Desparasitacion::class, 'mascota_id');
    }

    /**
     * Alergias registradas de la mascota, activas e inactivas.
     */
    public function alergias(): HasMany
    {
        return $this->hasMany(Alergia::class, 'mascota_id');
    }

    /**
     * Alergias vigentes de la mascota, de la más reciente a la más antigua.
     */
    public function alergiasActivas(): HasMany
    {
        return $this->alergias()
            ->where('activa', true)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    /**
     * Carga los datos de la cartilla: las `LIMITE_CARTILLA` + 1 vacunaciones
     * más recientes con su vacuna (la adicional solo indica que hay más) y las
     * alergias activas. Lo usan la ficha de la mascota y el expediente.
     */
    public function cargarCartilla(): static
    {
        return $this->load([
            'vacunaciones' => fn (HasMany $query) => $query
                ->with('vacuna:id,nombre')
                ->orderByDesc('fecha_aplicacion')
                ->orderByDesc('id')
                ->limit(self::LIMITE_CARTILLA + 1),
            'alergiasActivas',
        ]);
    }

    /**
     * Excluye las mascotas duplicadas que ya fueron fusionadas en otra.
     */
    #[Scope]
    protected function sinFusionar(Builder $query): void
    {
        $query->whereNull('mascotas.fusionado_en_id');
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
