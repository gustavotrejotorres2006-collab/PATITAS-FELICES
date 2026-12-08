<?php

namespace Database\Factories;

use App\Models\LoteInventario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de lotes de inventario (`lotes_inventario`).
 *
 * El modelo no usa `HasFactory`: se instancia con `LoteInventarioFactory::new()`.
 *
 * Advertencia: esta factory NO genera el `MovimientoInventario` de entrada que
 * producción registra al recibir una compra o crear un lote. Las existencias se
 * calculan desde `cantidad_disponible`, pero las pruebas que verifiquen el kardex
 * deben crear el movimiento o usar `InventarioService`.
 *
 * Estados válidos de la columna `estado`: 'disponible' y 'agotado'. Un lote
 * caducado conserva 'disponible' y se excluye por `fecha_caducidad < hoy`.
 *
 * @extends Factory<LoteInventario>
 */
class LoteInventarioFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<LoteInventario>
     */
    protected $model = LoteInventario::class;

    /**
     * Estado por defecto: 10 unidades disponibles que caducan en seis meses.
     *
     * @return array{producto_id: ProductoFactory, compra_detalle_id: null, numero_lote: string, fecha_caducidad: string, cantidad_inicial: float, cantidad_disponible: float, costo_unitario: float, estado: string}
     */
    public function definition(): array
    {
        return [
            'producto_id' => ProductoFactory::new(),
            'compra_detalle_id' => null,
            'numero_lote' => 'LOT-'.Str::upper((string) Str::ulid()),
            'fecha_caducidad' => today()->addMonths(6)->toDateString(),
            'cantidad_inicial' => 10.0,
            'cantidad_disponible' => 10.0,
            'costo_unitario' => 5.0,
            'estado' => 'disponible',
        ];
    }

    /**
     * Fija la cantidad inicial y disponible del lote.
     */
    public function cantidad(float $cantidad): static
    {
        return $this->state(fn (array $attributes): array => [
            'cantidad_inicial' => $cantidad,
            'cantidad_disponible' => $cantidad,
        ]);
    }

    /**
     * Lote caducado ayer; conserva el estado 'disponible' (no existe el estado 'vencido').
     */
    public function vencido(): static
    {
        return $this->state(fn (array $attributes): array => [
            'fecha_caducidad' => today()->subDay()->toDateString(),
        ]);
    }

    /**
     * Lote sin existencias, con el estado que deja `consume()` al vaciarlo.
     */
    public function agotado(): static
    {
        return $this->state(fn (array $attributes): array => [
            'cantidad_disponible' => 0.0,
            'estado' => 'agotado',
        ]);
    }

    /**
     * Lote sin fecha de caducidad (`consume()` lo despacha al final del FIFO).
     */
    public function sinCaducidad(): static
    {
        return $this->state(fn (array $attributes): array => [
            'fecha_caducidad' => null,
        ]);
    }

    /**
     * Lote que caduca dentro de `$dias` días (0 = hoy, aún vigente).
     */
    public function caducaEn(int $dias): static
    {
        return $this->state(fn (array $attributes): array => [
            'fecha_caducidad' => today()->addDays($dias)->toDateString(),
        ]);
    }
}
