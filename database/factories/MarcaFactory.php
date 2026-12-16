<?php

namespace Database\Factories;

use App\Models\Marca;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de marcas (`marcas`). El modelo no usa `HasFactory`: se instancia
 * con `MarcaFactory::new()`.
 *
 * @extends Factory<Marca>
 */
class MarcaFactory extends Factory
{
    /**
     * @var class-string<Marca>
     */
    protected $model = Marca::class;

    /**
     * @return array{nombre: string, slug: string, activo: bool}
     */
    public function definition(): array
    {
        $nombre = Str::ucfirst(fake()->unique()->company());

        return [
            'nombre' => $nombre,
            'slug' => Str::slug($nombre),
            'activo' => true,
        ];
    }
}
