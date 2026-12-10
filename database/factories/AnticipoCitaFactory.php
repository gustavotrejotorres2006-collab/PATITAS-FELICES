<?php

namespace Database\Factories;

use App\Models\AnticipoCita;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnticipoCita>
 */
class AnticipoCitaFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'cita_id' => CitaFactory::new(),
            'monto' => '100.00',
            'estado' => 'pendiente',
        ];
    }
}
