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

    /**
     * Pago heredado de la API de Preferences: tiene preferencia y su enlace
     * `init_point`, y recibe avisos `payment`.
     */
    public function heredadoDePreferences(): static
    {
        return $this->state(function (): array {
            $preferenceId = 'preferencia-'.Str::lower((string) Str::ulid());

            return [
                'preference_id' => $preferenceId,
                'payload_resumen' => [
                    'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id='.$preferenceId,
                ],
            ];
        });
    }
}
