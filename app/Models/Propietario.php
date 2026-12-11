<?php

namespace App\Models;

use App\Services\PropietarioService;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Propietario extends Model
{
    use SoftDeletes;

    /**
     * Origen de la ficha: capturada por el personal de la clínica.
     */
    public const ORIGEN_CLINICA = 'clinica';

    /**
     * Origen de la ficha: registrada por el propio cliente desde el portal de propietarios.
     */
    public const ORIGEN_PORTAL = 'portal';

    /**
     * Valores válidos de la columna `origen`.
     *
     * @var list<string>
     */
    public const ORIGENES = [self::ORIGEN_CLINICA, self::ORIGEN_PORTAL];

    protected $table = 'propietarios';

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
     * Atributos asignables masivamente. `user_id` queda fuera a propósito: la
     * cuenta del propietario solo la asigna o retira `VinculacionPropietarioService`.
     * `origen` tampoco es asignable: vale `clinica` por defecto y solo el alta
     * desde el portal de propietarios lo fija explícitamente (`forceFill()`)
     * a `portal`, de modo que un formulario no pueda falsearlo.
     *
     * @var list<string>
     */
    protected $fillable = ['codigo', 'nombre', 'apellido', 'telefono', 'email', 'direccion', 'estado'];

    /**
     * Conversiones de atributos. Las columnas de fusión (`fusionado_en_id`,
     * `fusionado_at`, `fusionado_por`) no son asignables masivamente: solo las
     * escribe el servicio de fusión con `forceFill()`.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'deleted_at' => 'datetime',
        'fusionado_at' => 'datetime',
    ];

    /**
     * Impide el borrado definitivo (`forceDelete()`) de un propietario con
     * historial delegando en `PropietarioService::asegurarEliminacionDefinitivaPermitida()`.
     *
     * El borrado lógico (`delete()`) no se ve afectado. Un borrado masivo por
     * query builder o `forceDeleteQuietly()` no dispara eventos de modelo y queda
     * protegido únicamente por las llaves foráneas de la base de datos.
     */
    protected static function booted(): void
    {
        static::forceDeleting(function (Propietario $propietario): void {
            app(PropietarioService::class)->asegurarEliminacionDefinitivaPermitida($propietario);
        });
    }

    /**
     * Teléfono del propietario. Al asignarlo se recalcula también
     * `telefono_normalizado` con `normalizarTelefono()`.
     *
     * Las escrituras por query builder (`DB::table()`, `update()` masivo) no
     * pasan por este mutator y deben calcular la columna por su cuenta.
     *
     * @return Attribute<?string, ?string>
     */
    protected function telefono(): Attribute
    {
        return Attribute::make(
            set: fn (?string $value): array => [
                'telefono' => $value,
                'telefono_normalizado' => self::normalizarTelefono($value),
            ],
        );
    }

    /**
     * Conserva solo los dígitos del teléfono para comparar propietarios
     * duplicados: devuelve NULL si es nulo o tiene menos de 7 dígitos y, si
     * tiene más de 10, los últimos 10 (descarta la lada internacional).
     */
    public static function normalizarTelefono(?string $telefono): ?string
    {
        $digitos = preg_replace('/\D+/', '', (string) $telefono);

        if (strlen($digitos) < 7) {
            return null;
        }

        return substr($digitos, -10);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Propietario que conserva la información cuando este fue fusionado en él.
     */
    public function fusionadoEn(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'fusionado_en_id');
    }

    /**
     * Usuario que ejecutó la fusión de este propietario.
     */
    public function fusionadoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'fusionado_por');
    }

    /**
     * Indica si este propietario es un duplicado ya fusionado en otro.
     */
    public function estaFusionado(): bool
    {
        return $this->fusionado_en_id !== null;
    }

    public function mascotas(): BelongsToMany
    {
        return $this->belongsToMany(Mascota::class, 'mascota_propietario', 'propietario_id', 'mascota_id')
            ->withPivot(['es_principal', 'fecha_inicio', 'fecha_fin', 'estado'])
            ->withTimestamps();
    }

    public function citas(): HasMany
    {
        return $this->hasMany(Cita::class, 'propietario_id');
    }

    /**
     * Bitácora de vinculaciones con cuentas de usuario, de la más reciente a la más antigua.
     */
    public function vinculaciones(): HasMany
    {
        return $this->hasMany(VinculacionPropietario::class, 'propietario_id')
            ->orderByDesc('vinculaciones_propietario.created_at')
            ->orderByDesc('vinculaciones_propietario.id');
    }

    /**
     * Limita la consulta a los propietarios que aún no están vinculados a una cuenta.
     */
    #[Scope]
    protected function sinCuenta(Builder $query): void
    {
        $query->whereNull('propietarios.user_id');
    }

    /**
     * Excluye los propietarios duplicados que ya fueron fusionados en otro.
     */
    #[Scope]
    protected function sinFusionar(Builder $query): void
    {
        $query->whereNull('propietarios.fusionado_en_id');
    }

    /**
     * Limita la consulta a los propietarios activos.
     */
    #[Scope]
    protected function activo(Builder $query): void
    {
        $query->where('propietarios.estado', 'activo');
    }

    /**
     * Busca propietarios cuyo código, nombre, apellido, teléfono o correo
     * contengan el término indicado (LIKE con bindings). Los comodines `%` y
     * `_` y la barra invertida del término se escapan para que se busquen
     * literalmente (`ESCAPE '\'`, portable entre SQLite y MariaDB).
     */
    #[Scope]
    protected function buscar(Builder $query, string $termino): void
    {
        $patron = '%'.self::escaparLike($termino).'%';

        $query->where(function (Builder $query) use ($patron): void {
            foreach (['codigo', 'nombre', 'apellido', 'telefono', 'email'] as $columna) {
                $query->orWhereRaw("propietarios.{$columna} LIKE ? ESCAPE ?", [$patron, '\\']);
            }
        });
    }

    /**
     * Escapa `\`, `%` y `_` para usar el término como texto literal dentro de
     * un patrón LIKE con `ESCAPE '\'`.
     */
    public static function escaparLike(string $termino): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $termino);
    }
}
