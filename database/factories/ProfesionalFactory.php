<?php

namespace Database\Factories;

use App\Models\Especialidad;
use App\Models\Profesional;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory de profesionales (`profesionales`).
 *
 * El modelo no usa `HasFactory`: se instancia con `ProfesionalFactory::new()`.
 * Por defecto el profesional NO tiene usuario; los flujos del portal veterinario
 * (`$request->user()->profesional`) requieren `veterinario()` o `conUsuario()`.
 *
 * @extends Factory<Profesional>
 */
class ProfesionalFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Profesional>
     */
    protected $model = Profesional::class;

    /**
     * Estado por defecto: profesional activo sin cuenta de usuario.
     *
     * @return array{user_id: null, nombre: string, apellido: string, cedula_profesional: string, telefono: string, estado: string}
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'cedula_profesional' => fake()->numerify('########'),
            'telefono' => fake()->numerify('55########'),
            'estado' => 'activo',
        ];
    }

    /**
     * Profesional inactivo (rechazado por citas, cirugías y portal veterinario).
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }

    /**
     * Vincula el profesional a un usuario. Si no se indica, crea un usuario
     * activo con rol Veterinario. `user_id` es único: no reutilices un usuario
     * que ya tenga profesional.
     */
    public function conUsuario(?User $usuario = null): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $usuario?->id ?? UserFactory::new()->veterinario(),
        ]);
    }

    /**
     * Profesional con usuario Veterinario propio (atajo de `conUsuario()`).
     */
    public function veterinario(): static
    {
        return $this->conUsuario();
    }

    /**
     * Asocia una especialidad por nombre (`profesional_especialidad`), creándola
     * activa si no existe. Puede encadenarse varias veces.
     */
    public function conEspecialidad(string $nombre): static
    {
        return $this->afterCreating(function (Profesional $profesional) use ($nombre): void {
            $especialidad = Especialidad::query()->firstOrCreate(['nombre' => $nombre], ['activo' => true]);

            $profesional->especialidades()->syncWithoutDetaching([
                $especialidad->id => ['created_at' => now(), 'updated_at' => now()],
            ]);
        });
    }
}
