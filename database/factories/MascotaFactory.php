<?php

namespace Database\Factories;

use App\Models\Mascota;
use App\Models\Propietario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de mascotas (`mascotas`).
 *
 * El modelo no usa `HasFactory`: se instancia con `MascotaFactory::new()`.
 * Por defecto la mascota NO tiene propietario; usa `conPropietario()` cuando el
 * flujo lo requiera (citas, atenciones, cirugías).
 *
 * @extends Factory<Mascota>
 */
class MascotaFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Mascota>
     */
    protected $model = Mascota::class;

    /**
     * Estado por defecto: perro activo y sin validación.
     *
     * El código sigue el formato de `MascotaService::create()`; `especie` y `sexo`
     * usan los valores aceptados por `MascotaController`.
     *
     * @return array{codigo: string, nombre: string, especie: string, raza: string, sexo: string, fecha_nacimiento: string, color: string, esterilizado: bool, foto_path: null, observaciones: null, estado: string, validado_por: null, validado_at: null}
     */
    public function definition(): array
    {
        return [
            'codigo' => 'M-'.Str::upper((string) Str::ulid()),
            'nombre' => fake()->firstName(),
            'especie' => 'perro',
            'raza' => 'Mestizo',
            'sexo' => fake()->randomElement(['macho', 'hembra']),
            'fecha_nacimiento' => fake()->dateTimeBetween('-10 years', '-3 months')->format('Y-m-d'),
            'color' => fake()->safeColorName(),
            'esterilizado' => false,
            'foto_path' => null,
            'observaciones' => null,
            'estado' => 'activo',
            'validado_por' => null,
            'validado_at' => null,
        ];
    }

    /**
     * Mascota inactiva.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }

    /**
     * Duplicado ya fusionado en `$destino`: inactivo y con la trazabilidad de la
     * fusión. `fusionado_por` queda nulo salvo que se indique con `state()`.
     */
    public function fusionadaEn(Mascota $destino): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
            'fusionado_en_id' => $destino->getKey(),
            'fusionado_at' => now(),
        ]);
    }

    /**
     * Mascota registrada por el cliente desde el portal de propietarios
     * (origen `portal`), sin validar por el personal.
     */
    public function desdePortal(): static
    {
        return $this->state(fn (array $attributes): array => [
            'origen' => Mascota::ORIGEN_PORTAL,
            'validado_por' => null,
            'validado_at' => null,
        ]);
    }

    /**
     * Mascota de especie gato.
     */
    public function gato(): static
    {
        return $this->state(fn (array $attributes): array => [
            'especie' => 'gato',
            'raza' => 'Doméstico de pelo corto',
        ]);
    }

    /**
     * Vincula la mascota a un propietario mediante el pivote `mascota_propietario`.
     *
     * Si no se indica propietario, se crea uno activo. Con `$estadoVinculo` distinto
     * de 'activo' el vínculo se registra con `fecha_fin` de hoy (vínculo histórico).
     */
    public function conPropietario(
        ?Propietario $propietario = null,
        bool $principal = true,
        string $estadoVinculo = 'activo',
    ): static {
        return $this->hasAttached(
            $propietario ?? PropietarioFactory::new(),
            fn (): array => [
                'es_principal' => $principal,
                'estado' => $estadoVinculo,
                'fecha_inicio' => today()->toDateString(),
                'fecha_fin' => $estadoVinculo === 'activo' ? null : today()->toDateString(),
            ],
            'propietarios',
        );
    }

    /**
     * Vincula la mascota a un propietario con el vínculo inactivo: el controlador
     * de citas rechaza a ese propietario para la mascota.
     */
    public function conVinculoInactivo(?Propietario $propietario = null): static
    {
        return $this->conPropietario($propietario, true, 'inactivo');
    }
}
