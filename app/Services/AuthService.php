<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AuthService
{
    /**
     * Mensaje para las cuentas de cliente (rol «Propietario»), que no inician
     * sesión con contraseña sino con su cuenta de Google.
     */
    public const MENSAJE_CUENTA_CLIENTE = 'Las cuentas de cliente inician sesión con «Continuar con Google».';

    /**
     * Autentica al usuario solo si su cuenta está activa y tiene un rol activo.
     *
     * Todo rechazo devuelve el mismo mensaje genérico para no revelar si la
     * cuenta existe, está inactiva o carece de rol (evita la enumeración de cuentas).
     * La única excepción es la cuenta de cliente (rol «Propietario»): solo
     * después de validar la contraseña se informa que no tiene acceso al
     * portal, y nunca se inicia su sesión.
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ValidationException
     */
    public function login(array $credentials): User
    {
        $esCuentaCliente = false;

        $authenticated = Auth::attemptWhen(
            [
                ...$credentials,
                'estado' => 'activo',
                fn (Builder $query) => $query->whereHas(
                    'role',
                    fn (Builder $role) => $role->where('activo', true),
                ),
            ],
            function (User $user) use (&$esCuentaCliente): bool {
                $esCuentaCliente = $user->esPropietario();

                return ! $esCuentaCliente;
            },
        );

        if ($esCuentaCliente) {
            throw ValidationException::withMessages([
                'email' => [self::MENSAJE_CUENTA_CLIENTE],
            ]);
        }

        if (! $authenticated) {
            throw ValidationException::withMessages([
                'email' => ['Las credenciales proporcionadas no son válidas.'],
            ]);
        }

        $user = Auth::user();

        if (! $user instanceof User) {
            throw ValidationException::withMessages([
                'email' => ['No se pudo recuperar la sesión del usuario.'],
            ]);
        }

        return $user;
    }

    public function logout(): void
    {
        Auth::logout();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function register(array $data): User
    {
        $usuario = new User([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make((string) $data['password']),
            'telefono' => $data['telefono'] ?? null,
        ]);
        $usuario->forceFill(['estado' => $data['estado'] ?? 'activo'])->save();

        return $usuario;
    }
}
