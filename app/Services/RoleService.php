<?php

namespace App\Services;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class RoleService
{
    /**
     * Descripción con la que se crea cada rol del personal si aún no existe.
     */
    private const DESCRIPCIONES_PERSONAL = [
        'Superadministrador' => 'Cuenta principal del portal',
        'Administrador' => 'Acceso administrador al portal',
        'Recepcionista' => 'Acceso a la agenda y al registro de clientes.',
        'Veterinario' => 'Acceso al módulo médico y a expedientes clínicos.',
    ];

    /**
     * Nombre con el que se crea el rol de las cuentas de cliente.
     */
    private const NOMBRE_ROL_PROPIETARIO = 'Propietario';

    /**
     * Descripción con la que se crea el rol de las cuentas de cliente.
     */
    private const DESCRIPCION_ROL_PROPIETARIO = 'Cuenta de cliente del portal de propietarios.';

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Role
    {
        return Role::query()->create($data);
    }

    /**
     * Rol del personal con el nombre indicado (sin distinguir mayúsculas),
     * creándolo activo si aún no existe, igual que `app:create-administrator`.
     *
     * @throws InvalidArgumentException si el nombre no es un rol del personal.
     * @throws ValidationException si el rol existe pero está desactivado.
     */
    public function rolPersonal(string $nombre): Role
    {
        $nombreCanonico = collect(User::ROLES_PERSONAL)
            ->first(fn (string $rol): bool => strtolower($rol) === strtolower(trim($nombre)));

        if ($nombreCanonico === null) {
            throw new InvalidArgumentException("«{$nombre}» no es un rol del personal.");
        }

        $rol = Role::query()->whereRaw('LOWER(nombre) = ?', [strtolower($nombreCanonico)])->orderBy('id')->first()
            ?? Role::query()->create([
                'nombre' => $nombreCanonico,
                'descripcion' => self::DESCRIPCIONES_PERSONAL[$nombreCanonico],
                'activo' => true,
            ]);

        if (! $rol->activo) {
            throw ValidationException::withMessages([
                'rol' => "El rol {$nombreCanonico} está desactivado; actívalo antes de asignarlo.",
            ]);
        }

        return $rol;
    }

    /**
     * Rol de las cuentas de cliente «Propietario» (sin distinguir mayúsculas),
     * creándolo activo si aún no existe.
     *
     * @throws ValidationException si el rol existe pero está desactivado.
     */
    public function rolPropietario(): Role
    {
        $rol = Role::query()->whereRaw('LOWER(nombre) = ?', [User::ROL_PROPIETARIO])->orderBy('id')->first()
            ?? Role::query()->create([
                'nombre' => self::NOMBRE_ROL_PROPIETARIO,
                'descripcion' => self::DESCRIPCION_ROL_PROPIETARIO,
                'activo' => true,
            ]);

        if (! $rol->activo) {
            throw ValidationException::withMessages([
                'rol' => 'El rol '.self::NOMBRE_ROL_PROPIETARIO.' está desactivado; actívalo antes de asignarlo.',
            ]);
        }

        return $rol;
    }

    /**
     * @return Collection<int, Role>
     */
    public function listActive(): Collection
    {
        return Role::query()->where('activo', true)->get();
    }

    /**
     * @param  array<int, int>  $permissionIds
     */
    public function syncPermissions(Role $role, array $permissionIds): Role
    {
        $role->permissions()->sync($permissionIds);

        return $role->fresh();
    }

    public function assignPermissionToRole(Role $role, Permission $permission): Role
    {
        $role->permissions()->syncWithoutDetaching([$permission->id]);

        return $role->fresh();
    }
}
