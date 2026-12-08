<?php

namespace Database\Factories;

use App\Models\EspacioClinico;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de espacios clínicos (`espacios_clinicos`).
 *
 * El modelo no usa `HasFactory`: se instancia con `EspacioClinicoFactory::new()`.
 * Valores reales usados por `HospitalizacionService` y `HospitalizacionController`:
 * `tipo` ∈ {quirofano, hospitalizacion}; `estado` ∈ {disponible, ocupado, limpieza}.
 *
 * @extends Factory<EspacioClinico>
 */
class EspacioClinicoFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<EspacioClinico>
     */
    protected $model = EspacioClinico::class;

    /**
     * Estado por defecto: quirófano activo y disponible (igual que `createSpace()`).
     *
     * `nombre` es único en la tabla, por eso lleva un sufijo ULID.
     *
     * @return array{nombre: string, tipo: string, estado: string, activo: bool, desinfectado_at: null, desinfectado_por: null, creado_por: null}
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Espacio '.Str::upper((string) Str::ulid()),
            'tipo' => 'quirofano',
            'estado' => 'disponible',
            'activo' => true,
            'desinfectado_at' => null,
            'desinfectado_por' => null,
            'creado_por' => null,
        ];
    }

    /**
     * Espacio de tipo quirófano.
     */
    public function quirofano(): static
    {
        return $this->state(fn (array $attributes): array => [
            'tipo' => 'quirofano',
        ]);
    }

    /**
     * Espacio de tipo hospitalización (cama).
     */
    public function hospitalizacion(): static
    {
        return $this->state(fn (array $attributes): array => [
            'tipo' => 'hospitalizacion',
        ]);
    }

    /**
     * Espacio ocupado (por ejemplo, cama con paciente internado).
     */
    public function ocupado(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'ocupado',
        ]);
    }

    /**
     * Espacio pendiente de desinfección (único estado que acepta `disinfect()`).
     */
    public function enLimpieza(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'limpieza',
        ]);
    }

    /**
     * Espacio dado de baja (`activo` = false).
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'activo' => false,
        ]);
    }
}
