<?php

namespace Database\Factories;

use App\Models\PagoEnLinea;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PagoEnLinea>
 */
class PagoEnLineaFactory extends Factory
{
    /**
     * Define los atributos por defecto del pago.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pagable_type' => 'App\\Models\\Pedido',
            'pagable_id' => fake()->unique()->numberBetween(1, 100000),
            'external_reference' => (string) Str::ulid(),
            'estado_mp' => 'pending',
            'monto' => 12500,
            'moneda' => 'MXN',
            'idempotency_key' => (string) Str::uuid(),
        ];
    }
}
