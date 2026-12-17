<?php

namespace Database\Factories;

use App\Models\WebhookMercadoPago;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<WebhookMercadoPago>
 */
class WebhookMercadoPagoFactory extends Factory
{
    /**
     * Define los atributos por defecto de la notificación.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'request_id' => (string) Str::uuid(),
            'tipo' => 'payment',
            'data_id' => (string) fake()->unique()->numberBetween(1, 1000000000),
            'firma_valida' => true,
        ];
    }
}
