<?php

namespace App\Models;

use App\Services\PropietarioService;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Propietario extends Model
{
    use SoftDeletes;

    protected $table = 'propietarios';

    /**
     * Atributos asignables masivamente. `user_id` queda fuera a propósito: la
     * cuenta del propietario solo la asigna o retira `VinculacionPropietarioService`.
     *
     * @var list<string>
     */
    protected $fillable = ['codigo', 'nombre', 'apellido', 'telefono', 'email', 'direccion', 'estado'];

    protected $casts = [
        'deleted_at' => 'datetime',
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

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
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
