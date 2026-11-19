<?php

namespace Database\Factories;

use App\Models\Especialidad;
use App\Models\Profesional;
use App\Models\User;
use DateTimeInterface;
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

    /**
     * Crea un horario activo por cada día indicado (ISO-8601: 1 = lunes … 7 = domingo)
     * con el mismo tramo `H:i`. Los días repetidos se ignoran para no duplicar
     * horarios del mismo día. Un profesional sin horarios activos no tiene
     * restricción horaria.
     *
     * @param  list<int>  $dias
     */
    public function conHorario(array $dias = [1, 2, 3, 4, 5, 6, 7], string $inicio = '08:00', string $fin = '20:00'): static
    {
        return $this->afterCreating(function (Profesional $profesional) use ($dias, $inicio, $fin): void {
            foreach (array_unique($dias) as $dia) {
                HorarioProfesionalFactory::new()
                    ->dia((int) $dia)
                    ->entre($inicio, $fin)
                    ->create(['profesional_id' => $profesional->id]);
            }
        });
    }

    /**
     * Crea un bloqueo de agenda del profesional en el intervalo indicado.
     */
    public function conBloqueo(DateTimeInterface $inicio, DateTimeInterface $fin): static
    {
        return $this->afterCreating(function (Profesional $profesional) use ($inicio, $fin): void {
            BloqueoAgendaFactory::new()
                ->paraProfesional($profesional)
                ->entre($inicio, $fin)
                ->create();
        });
    }
}
