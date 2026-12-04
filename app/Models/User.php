<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Nombre (en minúsculas) del rol de las cuentas de cliente.
     */
    public const ROL_PROPIETARIO = 'propietario';

    /**
     * Roles del personal de la clínica (cuentas con acceso al portal).
     *
     * @var list<string>
     */
    public const ROLES_PERSONAL = ['Administrador', 'Recepcionista', 'Veterinario'];

    /**
     * Roles que el Administrador puede asignar desde la gestión de usuarios.
     * El rol Veterinario se asigna al vincular la cuenta desde la ficha del profesional.
     *
     * @var list<string>
     */
    public const ROLES_ASIGNABLES = ['Administrador', 'Recepcionista'];

    /**
     * Atributos asignables en masa. `role_id` y `estado` se excluyen a
     * propósito: definen el acceso al portal y solo se asignan de forma
     * explícita (`forceFill`) desde `UserService`, el comando
     * `app:create-administrator` y los seeders.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'telefono',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role_id' => 'integer',
        ];
    }

    /**
     * Nombre de la ruta de inicio del portal a la que el rol del usuario tiene acceso.
     */
    public function portalHomeRouteName(): string
    {
        return match (strtolower($this->role?->nombre ?? '')) {
            'recepcionista' => 'portal.citas.index',
            'veterinario' => 'portal.atenciones.index',
            default => 'portal.dashboard',
        };
    }

    /**
     * Indica si el usuario tiene el rol de Administrador (sin distinguir mayúsculas).
     */
    public function esAdministrador(): bool
    {
        return strtolower($this->role?->nombre ?? '') === 'administrador';
    }

    /**
     * Indica si el usuario tiene el rol de cliente «Propietario» (sin distinguir mayúsculas).
     */
    public function esPropietario(): bool
    {
        return strtolower($this->role?->nombre ?? '') === self::ROL_PROPIETARIO;
    }

    /**
     * Roles que se pueden elegir al editar la cuenta en la gestión de
     * usuarios: los asignables y, si es un rol del personal, el rol actual
     * (por ejemplo, un Veterinario sin profesional vinculado).
     *
     * @return list<string>
     */
    public function rolesSeleccionables(): array
    {
        $rolActual = $this->role?->nombre;
        $esRolPersonal = $rolActual !== null && in_array(
            strtolower($rolActual),
            array_map('strtolower', self::ROLES_PERSONAL),
            true,
        );

        return $esRolPersonal
            ? array_values(array_unique([...self::ROLES_ASIGNABLES, $rolActual]))
            : self::ROLES_ASIGNABLES;
    }

    /**
     * Limita la consulta a las cuentas de cliente utilizables: usuario activo
     * con el rol «Propietario» activo. Excluye por construcción al personal.
     */
    #[Scope]
    protected function cuentaPropietarioActiva(Builder $query): void
    {
        $query->where('users.estado', 'activo')
            ->whereHas('role', fn (Builder $role) => $role
                ->whereRaw('LOWER(roles.nombre) = ?', [self::ROL_PROPIETARIO])
                ->where('roles.activo', true));
    }

    /**
     * Limita la consulta a las cuentas del personal: excluye las de rol
     * «Propietario» (sin distinguir mayúsculas) e incluye las que no tienen rol.
     */
    #[Scope]
    protected function personal(Builder $query): void
    {
        $query->whereDoesntHave('role', fn (Builder $role) => $role
            ->whereRaw('LOWER(roles.nombre) = ?', [self::ROL_PROPIETARIO]));
    }

    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class, 'role_id');
    }

    /**
     * Fichas de propietario vinculadas a la cuenta. Se conserva por
     * compatibilidad; usa preferentemente `propietarios()`.
     */
    public function propietario(): HasMany
    {
        return $this->hasMany(Propietario::class, 'user_id');
    }

    /**
     * Fichas de propietario vinculadas a la cuenta (una cuenta puede agrupar varias).
     */
    public function propietarios(): HasMany
    {
        return $this->hasMany(Propietario::class, 'user_id');
    }

    public function profesional(): HasOne
    {
        return $this->hasOne(Profesional::class, 'user_id');
    }

    public function notificaciones(): HasMany
    {
        return $this->hasMany(Notificacion::class, 'user_id');
    }

    public function auditorias(): HasMany
    {
        return $this->hasMany(Auditoria::class, 'user_id');
    }
}
