<?php

namespace Database\Factories;

use App\Models\Propietario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de propietarios (`propietarios`).
 *
 * El modelo no usa `HasFactory`: se instancia con `PropietarioFactory::new()`.
 *
 * @extends Factory<Propietario>
 */
class PropietarioFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Propietario>
     */
    protected $model = Propietario::class;

    /**
     * Estado por defecto: propietario activo sin cuenta de usuario.
     *
     * El código sigue el formato de `PropietarioService::create()`.
     *
     * @return array{user_id: null, codigo: string, nombre: string, apellido: string, telefono: string, email: string, direccion: null, estado: string}
     */
    public function definition(): array
    {
        return [
            'user_id' => null,
            'codigo' => 'P-'.Str::upper((string) Str::ulid()),
            'nombre' => fake()->firstName(),
            'apellido' => fake()->lastName(),
            'telefono' => fake()->numerify('55########'),
            'email' => fake()->safeEmail(),
            'direccion' => null,
            'estado' => 'activo',
        ];
    }

    /**
     * Propietario inactivo (excluido de los selectores de citas).
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }

    /**
     * Ficha registrada por el propio cliente desde el portal de propietarios.
     */
    public function desdePortal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'origen' => Propietario::ORIGEN_PORTAL,
        ]);
    }

    /**
     * Duplicado ya fusionado en `$destino`: inactivo y con la trazabilidad de la
     * fusión. `fusionado_por` queda nulo salvo que se indique con `state()`.
     */
    public function fusionadoEn(Propietario $destino): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
            'fusionado_en_id' => $destino->getKey(),
            'fusionado_at' => now(),
        ]);
    }

    /**
     * Crea y vincula `$cantidad` mascotas mediante el pivote `mascota_propietario`,
     * con el propietario como principal y el vínculo activo desde hoy.
     */
    public function conMascotas(int $cantidad = 1): static
    {
        return $this->hasAttached(
            MascotaFactory::new()->count($cantidad),
            fn (): array => [
                'es_principal' => true,
                'estado' => 'activo',
                'fecha_inicio' => today()->toDateString(),
            ],
            'mascotas',
        );
    }
}
