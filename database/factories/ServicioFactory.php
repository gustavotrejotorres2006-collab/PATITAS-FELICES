<?php

namespace Database\Factories;

use App\Models\CategoriaServicio;
use App\Models\Servicio;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de servicios (`servicios`).
 *
 * El modelo no usa `HasFactory`: se instancia con `ServicioFactory::new()`.
 * La tabla usa la columna booleana `activo` (no `estado`).
 *
 * @extends Factory<Servicio>
 */
class ServicioFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Servicio>
     */
    protected $model = Servicio::class;

    /**
     * Estado por defecto: consulta activa de 30 minutos en la categoría "Consultas".
     *
     * El prefijo `SRV-` es propio de la factory: producción no genera códigos de servicio.
     *
     * @return array{categoria_id: \Closure(): int, codigo: string, nombre: string, descripcion: null, duracion_minutos: int, precio: string, requiere_atencion: bool, activo: bool}
     */
    public function definition(): array
    {
        return [
            'categoria_id' => fn (): int => $this->categoriaId('Consultas'),
            'codigo' => 'SRV-'.Str::upper((string) Str::ulid()),
            'nombre' => 'Consulta '.fake()->word(),
            'descripcion' => null,
            'duracion_minutos' => 30,
            'precio' => '350.00',
            'requiere_atencion' => true,
            'activo' => true,
        ];
    }

    /**
     * Servicio inactivo.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'activo' => false,
        ]);
    }

    /**
     * Asigna la categoría por nombre, creándola activa si no existe.
     */
    public function categoria(string $nombre): static
    {
        return $this->state(fn (array $attributes): array => [
            'categoria_id' => fn (): int => $this->categoriaId($nombre),
        ]);
    }

    /**
     * Servicio sin categoría.
     */
    public function sinCategoria(): static
    {
        return $this->state(fn (array $attributes): array => [
            'categoria_id' => null,
        ]);
    }

    /**
     * Servicio quirúrgico (categoría "Cirugía"): `CitaService::schedule()` lo
     * rechaza y exige programarlo desde el módulo de quirófano.
     */
    public function cirugia(): static
    {
        return $this->categoria('Cirugía')->state(fn (array $attributes): array => [
            'nombre' => 'Cirugía '.fake()->word(),
            'duracion_minutos' => 120,
        ]);
    }

    /**
     * Fija la duración del servicio en minutos.
     */
    public function duracion(int $minutos): static
    {
        return $this->state(fn (array $attributes): array => [
            'duracion_minutos' => $minutos,
        ]);
    }

    /**
     * Obtiene (o crea) el identificador de la categoría con el nombre dado.
     */
    private function categoriaId(string $nombre): int
    {
        return CategoriaServicio::query()->firstOrCreate(['nombre' => $nombre], ['activo' => true])->id;
    }
}
