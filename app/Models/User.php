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

    protected $fillable = [
        'name',
        'email',
        'password',
        'role_id',
        'estado',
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
