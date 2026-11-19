<?php

namespace App\Services;

use App\Models\BloqueoAgenda;
use App\Models\HorarioProfesional;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Verifica que un intervalo de agenda respete la jornada semanal
 * (`horarios_profesional`) y los bloqueos (`bloqueos_agenda`) de uno o
 * varios profesionales.
 */
class DisponibilidadAgendaService
{
    /**
     * Comprueba que el intervalo [inicio, fin] esté disponible para todos los
     * profesionales indicados.
     *
     * - Un profesional sin horarios activos no tiene restricción de jornada.
     * - Un profesional con horarios activos solo admite intervalos que caigan
     *   el mismo día dentro de un horario de ese día de la semana (ISO 1-7).
     * - Cualquier bloqueo del profesional, o de toda la clínica
     *   (`profesional_id` nulo), que se cruce con el intervalo lo rechaza.
     *
     * @param  iterable<int, Profesional>  $profesionales
     *
     * @throws ValidationException
     */
    public function ensureAvailable(
        iterable $profesionales,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        string $campo,
    ): void {
        $inicio = CarbonImmutable::instance($inicio);
        $fin = CarbonImmutable::instance($fin);

        $profesionalIds = [];

        foreach ($profesionales as $profesional) {
            $profesionalIds[] = (int) $profesional->getKey();
        }

        $profesionalIds = array_values(array_unique($profesionalIds));

        if ($profesionalIds === []) {
            return;
        }

        $this->ensureWithinWorkingHours($profesionalIds, $inicio, $fin, $campo);
        $this->ensureNotBlocked($profesionalIds, $inicio, $fin, $campo);
    }

    /**
     * Rechaza el intervalo si algún profesional con horarios activos no tiene
     * una jornada que lo contenga por completo.
     *
     * Las horas se normalizan en PHP a `H:i:s` porque SQLite conserva el
     * valor TIME tal como se guardó ('09:00') y MariaDB lo devuelve con
     * segundos ('09:00:00'); compararlas como texto en SQL daría resultados
     * incorrectos.
     *
     * @param  list<int>  $profesionalIds
     *
     * @throws ValidationException
     */
    private function ensureWithinWorkingHours(
        array $profesionalIds,
        CarbonImmutable $inicio,
        CarbonImmutable $fin,
        string $campo,
    ): void {
        $horariosPorProfesional = HorarioProfesional::query()
            ->whereIn('profesional_id', $profesionalIds)
            ->where('activo', true)
            ->get(['profesional_id', 'dia_semana', 'hora_inicio', 'hora_fin'])
            ->groupBy('profesional_id');

        $diaSemana = $inicio->isoWeekday();
        $horaInicio = $inicio->format('H:i:s');
        $horaFin = $fin->format('H:i:s');
        $mismoDia = $inicio->isSameDay($fin);

        foreach ($profesionalIds as $profesionalId) {
            $horarios = $horariosPorProfesional->get($profesionalId);

            if ($horarios === null || $horarios->isEmpty()) {
                continue;
            }

            $cabeEnJornada = $mismoDia && $horarios->contains(
                fn (HorarioProfesional $horario): bool => $horario->dia_semana === $diaSemana
                    && $this->normalizeTime((string) $horario->hora_inicio) <= $horaInicio
                    && $this->normalizeTime((string) $horario->hora_fin) >= $horaFin,
            );

            if (! $cabeEnJornada) {
                throw ValidationException::withMessages([
                    $campo => 'El horario solicitado está fuera de la jornada del profesional.',
                ]);
            }
        }
    }

    /**
     * Rechaza el intervalo si se cruza con un bloqueo de alguno de los
     * profesionales o con un cierre general de la clínica.
     *
     * @param  list<int>  $profesionalIds
     *
     * @throws ValidationException
     */
    private function ensureNotBlocked(
        array $profesionalIds,
        CarbonImmutable $inicio,
        CarbonImmutable $fin,
        string $campo,
    ): void {
        $bloqueado = BloqueoAgenda::query()
            ->where('inicio', '<', $fin->toDateTimeString())
            ->where('fin', '>', $inicio->toDateTimeString())
            ->where(function (Builder $query) use ($profesionalIds): void {
                $query->whereIn('profesional_id', $profesionalIds)
                    ->orWhereNull('profesional_id');
            })
            ->exists();

        if ($bloqueado) {
            throw ValidationException::withMessages([
                $campo => 'La agenda del profesional está bloqueada en ese horario.',
            ]);
        }
    }

    /**
     * Normaliza una hora almacenada ('9:00', '09:00' o '09:00:00') al formato `H:i:s`.
     */
    private function normalizeTime(string $hora): string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?/', trim($hora), $partes) !== 1) {
            return $hora;
        }

        return sprintf('%02d:%02d:%02d', (int) $partes[1], (int) $partes[2], (int) ($partes[3] ?? 0));
    }
}
