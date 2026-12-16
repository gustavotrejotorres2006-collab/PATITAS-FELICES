<?php

namespace Database\Factories;

use App\Models\Raza;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de razas (`razas`). El modelo no usa `HasFactory`: se instancia con
 * `RazaFactory::new()`. Por defecto crea también su especie.
 *
 * @extends Factory<Raza>
 */
class RazaFactory extends Factory
{
    /**
     * @var class-string<Raza>
     */
    protected $model = Raza::class;

    /**
     * @return array{especie_id: EspecieFactory, nombre: string, tipo: string, orden: int, activo: bool}
     */
    public function definition(): array
    {
        return [
            'especie_id' => EspecieFactory::new(),
            'nombre' => Str::ucfirst(fake()->unique()->words(2, true)),
            'tipo' => Raza::TIPO_RAZA,
            'orden' => 0,
            'activo' => true,
        ];
    }

    /**
     * Opción «Mestizo».
     */
    public function mestizo(): static
    {
        return $this->state(fn (): array => ['nombre' => 'Mestizo', 'tipo' => Raza::TIPO_MESTIZO]);
    }

    /**
     * Opción «Otra raza» (texto libre).
     */
    public function otra(): static
    {
        return $this->state(fn (): array => ['nombre' => 'Otra raza', 'tipo' => Raza::TIPO_OTRA]);
    }
}
