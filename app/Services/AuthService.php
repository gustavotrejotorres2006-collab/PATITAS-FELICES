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
     * Autentica al usuario solo si su cuenta está activa y tiene un rol activo.
     *
     * Todo rechazo devuelve el mismo mensaje genérico para no revelar si la
     * cuenta existe, está inactiva o carece de rol (evita la enumeración de cuentas).
     *
     * @param  array<string, mixed>  $credentials
     *
     * @throws ValidationException
     */
    public function login(array $credentials): User
    {
        $authenticated = Auth::attempt([
            ...$credentials,
            'estado' => 'activo',
            fn (Builder $query) => $query->whereHas(
                'role',
                fn (Builder $role) => $role->where('activo', true),
            ),
        ]);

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
        return User::query()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make((string) $data['password']),
            'estado' => $data['estado'] ?? 'activo',
            'telefono' => $data['telefono'] ?? null,
        ]);
    }
}
