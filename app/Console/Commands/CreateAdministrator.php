<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use App\Rules\CorreoUsuarioDisponible;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea la cuenta principal del portal con el rol Superadministrador.
 *
 * Solo puede existir una: si ya hay un Superadministrador, el comando termina
 * sin pedir datos. Las cuentas de Administrador se crean después desde la
 * gestión de usuarios del portal.
 */
#[Signature('app:create-administrator {name?} {email?}')]
#[Description('Create the main account (Superadministrador) of the clinic portal')]
class CreateAdministrator extends Command
{
    public const MENSAJE_YA_EXISTE = 'Ya existe un Superadministrador. Crea las cuentas de Administrador desde la gestión de usuarios del portal.';

    public function handle(): int
    {
        if ($this->existeSuperadministrador()) {
            $this->error(self::MENSAJE_YA_EXISTE);

            return self::FAILURE;
        }

        $name = trim((string) ($this->argument('name') ?? $this->ask('Nombre del administrador')));
        $email = strtolower(trim((string) ($this->argument('email') ?? $this->ask('Correo electrónico'))));
        $password = (string) $this->secret('Contraseña del administrador (mínimo 12 caracteres)');
        $passwordConfirmation = (string) $this->secret('Confirma la contraseña');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $passwordConfirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', new CorreoUsuarioDisponible],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ], [
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña admite como máximo 72 caracteres.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $role = Role::query()->firstOrCreate(
            ['nombre' => User::ROL_SUPERADMINISTRADOR],
            ['descripcion' => 'Cuenta principal del portal', 'activo' => true],
        );

        if (! $role->activo) {
            $this->error('El rol Superadministrador está desactivado; actívalo antes de crear esta cuenta.');

            return self::FAILURE;
        }

        $administrador = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);
        $administrador->forceFill(['role_id' => $role->id, 'estado' => 'activo'])->save();

        $this->info('Cuenta de Superadministrador creada correctamente.');

        return self::SUCCESS;
    }

    /**
     * Indica si ya existe una cuenta con el rol Superadministrador.
     */
    private function existeSuperadministrador(): bool
    {
        return User::query()
            ->whereHas('role', fn (Builder $role) => $role->whereRaw('LOWER(roles.nombre) = ?', ['superadministrador']))
            ->exists();
    }
}
