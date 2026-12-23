<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;

/**
 * Cuenta de acceso del personal o de un cliente (rol Propietario).
 *
 * Implementa `MustVerifyEmail` para las cuentas de cliente registradas con
 * correo: el middleware `verified` solo se aplica a `mi-cuenta`, de modo que
 * las cuentas del personal no dependen de la verificación.
 */
#[Hidden(['password', 'remember_token', 'google_id'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Nombre (en minúsculas) del rol de las cuentas de cliente.
     */
    public const ROL_PROPIETARIO = 'propietario';

    /**
     * Rol de la cuenta principal del portal. Solo existe una cuenta con este
     * rol: la crea `app:create-administrator` y nunca se asigna desde la
     * gestión de usuarios.
     */
    public const ROL_SUPERADMINISTRADOR = 'Superadministrador';

    /**
     * Roles del personal de la clínica (cuentas con acceso al portal).
     *
     * @var list<string>
     */
    public const ROLES_PERSONAL = [self::ROL_SUPERADMINISTRADOR, 'Administrador', 'Recepcionista', 'Veterinario'];

    /**
     * Roles que un Administrador puede asignar desde la gestión de usuarios.
     * El rol Veterinario se asigna al vincular la cuenta desde la ficha del
     * profesional.
     *
     * @var list<string>
     */
    public const ROLES_ASIGNABLES = ['Recepcionista'];

    /**
     * Roles que el Superadministrador puede asignar: además de los del
     * Administrador, crea y gestiona las cuentas de Administrador.
     *
     * @var list<string>
     */
    public const ROLES_ASIGNABLES_SUPERADMINISTRADOR = ['Administrador', 'Recepcionista'];

    /**
     * Atributos asignables en masa. `role_id` y `estado` se excluyen a
     * propósito: definen el acceso al portal y solo se asignan de forma
     * explícita (`forceFill`) desde `UserService`, el comando
     * `app:create-administrator` y los seeders. Por el mismo motivo quedan
     * fuera `google_id` y `avatar_url`: identifican la cuenta de Google del
     * propietario y solo los asignan los servicios del portal de clientes.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'apellidos',
        'email',
        'password',
        'telefono',
    ];

    /**
     * Quien cambia su contraseña (aquí o por el correo de recuperación) deja
     * de estar «sin contraseña».
     */
    protected static function booted(): void
    {
        static::updating(function (self $usuario): void {
            if ($usuario->isDirty('password')) {
                $usuario->sin_contrasena = false;
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'sin_contrasena' => 'boolean',
            'role_id' => 'integer',
        ];
    }

    /**
     * Nombre sin los apellidos capturados en el registro. Si la cuenta no los
     * tiene (Google o cuentas anteriores), devuelve el nombre completo.
     */
    public function nombreDePila(): string
    {
        return $this->apellidos === null
            ? $this->name
            : Str::chopEnd($this->name, ' '.$this->apellidos);
    }

    /**
     * Nombre de la ruta de inicio del portal a la que el rol del usuario tiene acceso.
     */
    public function portalHomeRouteName(): string
    {
        return match (strtolower($this->role?->nombre ?? '')) {
            'recepcionista' => 'portal.citas.index',
            'veterinario' => 'portal.atenciones.index',
            self::ROL_PROPIETARIO => 'cliente.inicio',
            default => 'portal.dashboard',
        };
    }

    /**
     * Indica si el usuario tiene permisos de Administrador: el rol
     * Administrador o el Superadministrador, que hereda todos sus permisos
     * (sin distinguir mayúsculas).
     */
    public function esAdministrador(): bool
    {
        return in_array(strtolower($this->role?->nombre ?? ''), ['administrador', 'superadministrador'], true);
    }

    /**
     * Indica si el usuario es la cuenta principal (rol Superadministrador).
     */
    public function esSuperadministrador(): bool
    {
        return strtolower($this->role?->nombre ?? '') === 'superadministrador';
    }

    /**
     * Roles que este usuario puede asignar desde la gestión de usuarios.
     *
     * @return list<string>
     */
    public function rolesAsignables(): array
    {
        return $this->esSuperadministrador() ? self::ROLES_ASIGNABLES_SUPERADMINISTRADOR : self::ROLES_ASIGNABLES;
    }

    /**
     * Indica si este usuario puede editar o activar/desactivar la cuenta
     * indicada desde la gestión de usuarios:
     *
     * - la cuenta del Superadministrador solo la edita él mismo;
     * - las cuentas de Administrador las gestiona el Superadministrador (y
     *   cada Administrador la suya);
     * - el resto del personal lo gestiona cualquier Administrador.
     */
    public function puedeGestionarCuenta(User $cuenta): bool
    {
        if (! $this->esAdministrador()) {
            return false;
        }

        if ($cuenta->esSuperadministrador()) {
            return $this->is($cuenta);
        }

        if ($cuenta->esAdministrador()) {
            return $this->esSuperadministrador() || $this->is($cuenta);
        }

        return true;
    }

    /**
     * Indica si el usuario tiene el rol de cliente «Propietario» (sin distinguir mayúsculas).
     */
    public function esPropietario(): bool
    {
        return strtolower($this->role?->nombre ?? '') === self::ROL_PROPIETARIO;
    }

    /**
     * Roles que el actor puede elegir al editar esta cuenta en la gestión de
     * usuarios: los que el actor puede asignar y, si es un rol del personal,
     * el rol actual (por ejemplo, un Veterinario sin profesional vinculado).
     *
     * @return list<string>
     */
    public function rolesSeleccionables(User $actor): array
    {
        $asignables = $actor->rolesAsignables();
        $rolActual = $this->role?->nombre;
        $esRolPersonal = $rolActual !== null && in_array(
            strtolower($rolActual),
            array_map('strtolower', self::ROLES_PERSONAL),
            true,
        );

        return $esRolPersonal
            ? array_values(array_unique([...$asignables, $rolActual]))
            : $asignables;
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
