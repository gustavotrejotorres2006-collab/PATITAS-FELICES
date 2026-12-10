<?php

namespace Database\Factories;

use App\Models\Pedido;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Pedido>
 */
class PedidoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'folio' => 'PED-'.Str::upper((string) Str::ulid()),
            'user_id' => UserFactory::new()->propietario(),
            'propietario_id' => null,
            'estado' => Pedido::ESTADO_PENDIENTE_PAGO,
            'total' => '100.00',
            'reservado_hasta' => now()->addMinutes(30),
            'venta_id' => null,
            'entregado_por' => null,
            'entregado_at' => null,
            'cancelado_motivo' => null,
        ];
    }
}
