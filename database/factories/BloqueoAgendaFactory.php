<?php

namespace Database\Factories;

use App\Models\BloqueoAgenda;
use App\Models\Profesional;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory de bloqueos de agenda (`bloqueos_agenda`).
 *
 * El modelo no usa `HasFactory`: se instancia con `BloqueoAgendaFactory::new()`.
 * Un bloqueo con `profesional_id` nulo representa un cierre de toda la clínica
 * (ver `global()`). `creado_por` es opcional y queda nulo por defecto.
 *
 * @extends Factory<BloqueoAgenda>
 */
class BloqueoAgendaFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<BloqueoAgenda>
     */
    protected $model = BloqueoAgenda::class;

    /**
     * Estado por defecto: bloqueo de un profesional nuevo mañana de 12:00 a 14:00.
     *
     * @return array{profesional_id: ProfesionalFactory, inicio: DateTimeInterface, fin: DateTimeInterface, motivo: string, creado_por: null}
     */
    public function definition(): array
    {
        return [
            'profesional_id' => ProfesionalFactory::new(),
            'inicio' => now()->addDay()->setTime(12, 0),
            'fin' => now()->addDay()->setTime(14, 0),
            'motivo' => 'Bloqueo de agenda',
            'creado_por' => null,
        ];
    }

    /**
     * Cierre de toda la clínica (`profesional_id` = null): afecta a todos los profesionales.
     */
    public function global(): static
    {
        return $this->state(fn (array $attributes): array => [
            'profesional_id' => null,
            'motivo' => 'Cierre de la clínica',
        ]);
    }

    /**
     * Intervalo del bloqueo.
     */
    public function entre(DateTimeInterface $inicio, DateTimeInterface $fin): static
    {
        return $this->state(fn (array $attributes): array => [
            'inicio' => $inicio,
            'fin' => $fin,
        ]);
    }

    /**
     * Asigna el bloqueo a un profesional existente.
     */
    public function paraProfesional(Profesional $profesional): static
    {
        return $this->state(fn (array $attributes): array => [
            'profesional_id' => $profesional->id,
        ]);
    }
}
