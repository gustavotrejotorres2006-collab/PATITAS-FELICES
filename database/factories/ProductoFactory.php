<?php

namespace Database\Factories;

use App\Models\CatalogoVacuna;
use App\Models\Producto;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Factory de productos de inventario (`productos`).
 *
 * El modelo no usa `HasFactory`: se instancia con `ProductoFactory::new()`.
 * Por defecto el producto no tiene existencias; usa `conStock()` para crear un lote.
 *
 * @extends Factory<Producto>
 */
class ProductoFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<Producto>
     */
    protected $model = Producto::class;

    /**
     * Estado por defecto: producto activo de venta al público, sin lote ni caducidad.
     *
     * El prefijo `PRD-` es propio de la factory: producción recibe el código desde el formulario.
     *
     * @return array{categoria_id: null, codigo: string, codigo_barras: null, nombre: string, descripcion: null, unidad_base: string, costo_referencia: string, precio_venta: string, stock_minimo: string, stock_optimo: null, venta_publico: bool, uso_interno: bool, maneja_lote: bool, maneja_caducidad: bool, estado: string, publicado_tienda: bool, descripcion_tienda: null, foto_path: null}
     */
    public function definition(): array
    {
        return [
            'categoria_id' => null,
            'codigo' => 'PRD-'.Str::upper((string) Str::ulid()),
            'codigo_barras' => null,
            'nombre' => 'Producto '.fake()->word(),
            'descripcion' => null,
            'unidad_base' => 'pieza',
            'costo_referencia' => '50.00',
            'precio_venta' => '80.00',
            'stock_minimo' => '0.000',
            'stock_optimo' => null,
            'venta_publico' => true,
            'uso_interno' => false,
            'maneja_lote' => false,
            'maneja_caducidad' => false,
            'estado' => 'activo',
            'publicado_tienda' => false,
            'descripcion_tienda' => null,
            'foto_path' => null,
        ];
    }

    /**
     * Producto inactivo (rechazado por `consume()` y por las validaciones de compra).
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'estado' => 'inactivo',
        ]);
    }

    /**
     * Producto que se controla por número de lote.
     */
    public function manejaLote(): static
    {
        return $this->state(fn (array $attributes): array => [
            'maneja_lote' => true,
        ]);
    }

    /**
     * Producto con caducidad obligatoria al recibir compras.
     */
    public function manejaCaducidad(): static
    {
        return $this->state(fn (array $attributes): array => [
            'maneja_caducidad' => true,
        ]);
    }

    /**
     * Fija el stock mínimo usado por `lowStockProducts()`.
     */
    public function stockMinimo(float $cantidad): static
    {
        return $this->state(fn (array $attributes): array => [
            'stock_minimo' => $cantidad,
        ]);
    }

    /**
     * Crea un lote disponible y vigente con la cantidad indicada.
     *
     * No registra el `MovimientoInventario` de entrada (ver `LoteInventarioFactory`).
     */
    public function conStock(float $cantidad): static
    {
        return $this->has(LoteInventarioFactory::new()->cantidad($cantidad), 'lotes');
    }

    /**
     * Producto vinculado a una vacuna del catálogo (`catalogo_vacunas.producto_id`),
     * con el stock óptimo que usa `criticalVaccineProducts()` (umbral del 15 %).
     */
    public function vacuna(float $stockOptimo = 10): static
    {
        return $this
            ->state(fn (array $attributes): array => [
                'stock_optimo' => $stockOptimo,
                'uso_interno' => true,
            ])
            ->afterCreating(function (Producto $producto): void {
                CatalogoVacuna::query()->create([
                    'nombre' => 'Vacuna '.$producto->nombre,
                    'especie' => 'perro',
                    'descripcion' => null,
                    'activo' => true,
                    'producto_id' => $producto->id,
                ]);
            });
    }
}
