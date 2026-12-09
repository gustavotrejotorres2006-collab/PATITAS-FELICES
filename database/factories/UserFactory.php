<?php

namespace Database\Factories;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'estado' => 'activo',
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Asigna al usuario el rol indicado, creándolo activo si aún no existe.
     *
     * El nombre debe coincidir con el usado por `RoleMiddleware` en las rutas
     * (`role:Administrador,Recepcionista,Veterinario`); la comparación es
     * insensible a mayúsculas.
     */
    public function conRol(string $nombre): static
    {
        return $this->state(fn (array $attributes): array => [
            'role_id' => fn (): int => Role::query()
                ->firstOrCreate(['nombre' => $nombre], ['activo' => true])
                ->id,
        ]);
    }

    /**
     * Cuenta principal con rol Superadministrador.
     */
    public function superadministrador(): static
    {
        return $this->conRol('Superadministrador');
    }

    /**
     * Usuario con rol Administrador.
     */
    public function administrador(): static
    {
        return $this->conRol('Administrador');
    }

    /**
     * Usuario con rol Recepcionista.
     */
    public function recepcionista(): static
    {
        return $this->conRol('Recepcionista');
    }

    /**
     * Usuario con rol Veterinario.
     *
     * No crea el `Profesional` asociado; para ello usa `ProfesionalFactory::new()->veterinario()`.
     */
    public function veterinario(): static
    {
        return $this->conRol('Veterinario');
    }

    /**
     * Cuenta de cliente con rol Propietario.
     *
     * No vincula ninguna ficha de `propietarios`; para ello crea el
     * propietario con `PropietarioFactory` y asigna su `user_id`.
     */
    public function propietario(): static
    {
        return $this->conRol('Propietario');
    }

    /**
     * Cuenta vinculada a Google: `google_id` único y foto de perfil.
     */
    public function conGoogle(): static
    {
        return $this->state(fn (array $attributes): array => [
            'google_id' => (string) fake()->unique()->numerify('1####################'),
            'avatar_url' => 'https://lh3.googleusercontent.com/a/'.Str::random(32),
        ]);
    }

    /**
     * Usuario inactivo: `RoleMiddleware` y `AuthService` le niegan el acceso.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }
}
