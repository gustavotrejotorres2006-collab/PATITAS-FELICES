<?php

namespace Database\Factories;

use App\Models\Especie;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de especies (`especies`). El modelo no usa `HasFactory`: se
 * instancia con `EspecieFactory::new()`.
 *
 * @extends Factory<Especie>
 */
class EspecieFactory extends Factory
{
    /**
     * @var class-string<Especie>
     */
    protected $model = Especie::class;

    /**
     * @return array{clave: string, nombre: string, orden: int, activo: bool}
     */
    public function definition(): array
    {
        $nombre = Str::ucfirst(fake()->unique()->word());

        return [
            'clave' => Str::lower(Str::ascii($nombre)),
            'nombre' => $nombre,
            'orden' => 0,
            'activo' => true,
        ];
    }

    /**
     * Especie con la clave y el nombre indicados (p. ej. `perro`, «Perro»).
     */
    public function clave(string $clave, ?string $nombre = null): static
    {
        return $this->state(fn (): array => [
            'clave' => $clave,
            'nombre' => $nombre ?? Str::ucfirst($clave),
        ]);
    }

    /**
     * Especie inactiva.
     */
    public function inactiva(): static
    {
        return $this->state(fn (): array => ['activo' => false]);
    }
}
