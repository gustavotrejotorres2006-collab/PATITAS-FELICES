<?php

namespace Database\Factories;

use App\Models\HorarioProfesional;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory de horarios semanales de profesionales (`horarios_profesional`).
 *
 * El modelo no usa `HasFactory`: se instancia con `HorarioProfesionalFactory::new()`.
 * `dia_semana` sigue la numeración ISO-8601 (1 = lunes … 7 = domingo), igual que
 * `ProfesionalController::DIAS`. Las horas se guardan con formato `H:i`, el mismo
 * que valida y persiste `ProfesionalController` (`date_format:H:i`).
 *
 * La tabla no tiene índice único profesional + día: un mismo día puede tener
 * varios tramos, aunque el portal solo crea uno por día.
 *
 * @extends Factory<HorarioProfesional>
 */
class HorarioProfesionalFactory extends Factory
{
    /**
     * Modelo que construye la factory.
     *
     * @var class-string<HorarioProfesional>
     */
    protected $model = HorarioProfesional::class;

    /**
     * Estado por defecto: horario activo del lunes de 08:00 a 20:00 para un
     * profesional nuevo.
     *
     * @return array{profesional_id: ProfesionalFactory, dia_semana: int, hora_inicio: string, hora_fin: string, activo: bool}
     */
    public function definition(): array
    {
        return [
            'profesional_id' => ProfesionalFactory::new(),
            'dia_semana' => 1,
            'hora_inicio' => '08:00',
            'hora_fin' => '20:00',
            'activo' => true,
        ];
    }

    /**
     * Horario inactivo (`activo` = false): no cuenta como horario vigente.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes): array => [
            'activo' => false,
        ]);
    }

    /**
     * Día de la semana ISO-8601 del horario (1 = lunes … 7 = domingo).
     */
    public function dia(int $diaSemana): static
    {
        return $this->state(fn (array $attributes): array => [
            'dia_semana' => $diaSemana,
        ]);
    }

    /**
     * Tramo horario del día, con formato `H:i` (por ejemplo, '09:00' y '13:30').
     */
    public function entre(string $horaInicio, string $horaFin): static
    {
        return $this->state(fn (array $attributes): array => [
            'hora_inicio' => $horaInicio,
            'hora_fin' => $horaFin,
        ]);
    }
}
