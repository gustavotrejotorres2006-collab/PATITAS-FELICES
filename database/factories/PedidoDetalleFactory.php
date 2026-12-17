<?php

namespace Database\Factories;

use App\Models\Pedido;
use App\Models\PedidoDetalle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PedidoDetalle>
 */
class PedidoDetalleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pedido_id' => Pedido::factory(),
            'producto_id' => ProductoFactory::new(),
            'cantidad' => '1.000',
            'precio_unitario' => '100.00',
            'total' => '100.00',
        ];
    }
}
