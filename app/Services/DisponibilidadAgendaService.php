<?php

namespace App\Services;

use App\Models\BloqueoAgenda;
use App\Models\HorarioProfesional;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Verifica que un intervalo de agenda respete el estado, la jornada semanal
 * (`horarios_profesional`) y los bloqueos (`bloqueos_agenda`) de uno o
 * varios profesionales.
 */
class DisponibilidadAgendaService
{
    /**
     * Representación interna de las 24:00 (fin del día natural). Se compara
     * como texto con horas `H:i:s`, por lo que siempre es mayor que cualquier
     * hora real del día.
     */
    private const FIN_DEL_DIA = '24:00:00';

    /**
     * Comprueba que el intervalo [inicio, fin] esté disponible para todos los
     * profesionales indicados.
     *
     * - Un profesional inactivo nunca está disponible para agendar.
     * - Un profesional activo sin horarios activos no tiene restricción de
     *   jornada (agenda libre).
     * - Un profesional con horarios activos solo admite intervalos que caigan
     *   dentro de sus franjas. Con `clinica.opera_24_horas` desactivado, el
     *   intervalo debe iniciar y terminar el mismo día dentro de una franja de
     *   ese día de la semana (ISO 1-7); con la opción activada, el intervalo
     *   puede cruzar la medianoche y cada tramo diario debe caber en una
     *   franja de su propio día.
     * - Cualquier bloqueo del profesional, o de toda la clínica
     *   (`profesional_id` nulo), que se cruce con el intervalo lo rechaza.
     *
     * Las instancias recibidas deben ser las obtenidas con `lockForUpdate()`
     * dentro de la transacción del llamador, para que el estado evaluado sea
     * el vigente.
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
            if ($profesional->estado !== 'activo') {
                throw ValidationException::withMessages([
                    $campo => 'El profesional seleccionado está inactivo y no está disponible para agendar.',
                ]);
            }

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
     * franjas que lo contengan por completo.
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
        $horariosPorProfesional = $this->horariosActivosPorProfesional($profesionalIds);

        foreach ($profesionalIds as $profesionalId) {
            $horarios = $horariosPorProfesional->get($profesionalId, new Collection);

            if (! $this->cabeEnJornada($horarios, $inicio, $fin)) {
                throw ValidationException::withMessages([
                    $campo => 'El horario solicitado está fuera de la jornada del profesional.',
                ]);
            }
        }
    }

    /**
     * Carga las franjas activas de los profesionales indicados, agrupadas por
     * `profesional_id`, en una única consulta.
     *
     * @param  list<int>  $profesionalIds
     * @return Collection<int, Collection<int, HorarioProfesional>>
     */
    public function horariosActivosPorProfesional(array $profesionalIds): Collection
    {
        return HorarioProfesional::query()
            ->whereIn('profesional_id', $profesionalIds)
            ->where('activo', true)
            ->get(['profesional_id', 'dia_semana', 'hora_inicio', 'hora_fin'])
            ->groupBy('profesional_id')
            ->toBase();
    }

    /**
     * Indica si el intervalo cabe en la jornada definida por las franjas
     * activas de un profesional, según `clinica.opera_24_horas`.
     *
     * Sin franjas activas no hay restricción de jornada (agenda libre).
     *
     * @param  iterable<int, HorarioProfesional>  $horarios
     */
    public function cabeEnJornada(iterable $horarios, CarbonInterface $inicio, CarbonInterface $fin): bool
    {
        $horarios = Collection::make($horarios);

        if ($horarios->isEmpty()) {
            return true;
        }

        $opera24Horas = (bool) config('clinica.opera_24_horas', false);
        $segmentos = $this->dailySegments(
            CarbonImmutable::instance($inicio),
            CarbonImmutable::instance($fin),
            $opera24Horas,
        );

        return $this->segmentsFitSchedule($segmentos, $horarios, $opera24Horas);
    }

    /**
     * Indica si el intervalo está libre para un profesional, aplicando en
     * memoria las mismas comprobaciones que `ensureAvailable()` (estado,
     * jornada y bloqueos) sobre datos ya cargados.
     *
     * Es de uso informativo (por ejemplo, para sugerir horarios): no bloquea
     * filas, por lo que la autoridad final sigue siendo `ensureAvailable()`
     * dentro de la transacción de quien agenda.
     *
     * @param  iterable<int, HorarioProfesional>  $horarios  Franjas activas del profesional.
     * @param  iterable<int, BloqueoAgenda>  $bloqueos  Bloqueos del profesional y de la clínica.
     */
    public function intervaloDisponible(
        Profesional $profesional,
        CarbonInterface $inicio,
        CarbonInterface $fin,
        iterable $horarios,
        iterable $bloqueos,
    ): bool {
        return $profesional->estado === 'activo'
            && $this->cabeEnJornada($horarios, $inicio, $fin)
            && ! $this->cruzaBloqueo($bloqueos, $inicio, $fin);
    }

    /**
     * Divide el intervalo en tramos por día natural.
     *
     * - Sin operación 24 horas: devuelve un único tramo si el intervalo inicia
     *   y termina el mismo día, o una lista vacía (intervalo no admisible).
     * - Con operación 24 horas: devuelve `[inicio, 24:00)`, los días
     *   intermedios completos `[00:00, 24:00)` y `[00:00, fin]`. Un fin
     *   exactamente a las 00:00 cuenta como las 24:00 del día anterior y no
     *   genera un tramo vacío.
     *
     * @return list<array{dia: int, inicio: string, fin: string}>
     */
    private function dailySegments(CarbonImmutable $inicio, CarbonImmutable $fin, bool $opera24Horas): array
    {
        if (! $opera24Horas) {
            if (! $inicio->isSameDay($fin)) {
                return [];
            }

            return [[
                'dia' => $inicio->isoWeekday(),
                'inicio' => $inicio->format('H:i:s'),
                'fin' => $fin->format('H:i:s'),
            ]];
        }

        $segmentos = [];
        $cursor = $inicio;

        while ($cursor->startOfDay()->lt($fin->startOfDay())) {
            $segmentos[] = [
                'dia' => $cursor->isoWeekday(),
                'inicio' => $cursor->format('H:i:s'),
                'fin' => self::FIN_DEL_DIA,
            ];

            $cursor = $cursor->addDay()->startOfDay();
        }

        if ($segmentos === [] || $fin->gt($cursor)) {
            $segmentos[] = [
                'dia' => $cursor->isoWeekday(),
                'inicio' => $cursor->format('H:i:s'),
                'fin' => $fin->format('H:i:s'),
            ];
        }

        return $segmentos;
    }

    /**
     * Indica si cada tramo diario cabe en alguna franja activa de su propio
     * día de la semana. Una lista de tramos vacía nunca cabe.
     *
     * @param  list<array{dia: int, inicio: string, fin: string}>  $segmentos
     * @param  Collection<int, HorarioProfesional>  $horarios
     */
    private function segmentsFitSchedule(array $segmentos, Collection $horarios, bool $opera24Horas): bool
    {
        if ($segmentos === []) {
            return false;
        }

        foreach ($segmentos as $segmento) {
            $cabeEnFranja = $horarios->contains(
                fn (HorarioProfesional $horario): bool => $horario->dia_semana === $segmento['dia']
                    && $this->normalizeTime((string) $horario->hora_inicio) <= $segmento['inicio']
                    && $this->scheduleEndTime((string) $horario->hora_fin, $opera24Horas) >= $segmento['fin'],
            );

            if (! $cabeEnFranja) {
                return false;
            }
        }

        return true;
    }

    /**
     * Devuelve la hora de fin de una franja normalizada a `H:i:s`. Con
     * operación 24 horas, una franja que termina a las 23:59 (o 23:59:59) se
     * trata como abierta hasta las 24:00.
     */
    private function scheduleEndTime(string $horaFin, bool $opera24Horas): string
    {
        $horaFin = $this->normalizeTime($horaFin);

        if ($opera24Horas && str_starts_with($horaFin, '23:59:')) {
            return self::FIN_DEL_DIA;
        }

        return $horaFin;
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
        $bloqueos = $this->bloqueosQuery($profesionalIds, $inicio, $fin)->get(['inicio', 'fin']);

        if ($this->cruzaBloqueo($bloqueos, $inicio, $fin)) {
            throw ValidationException::withMessages([
                $campo => 'La agenda del profesional está bloqueada en ese horario.',
            ]);
        }
    }

    /**
     * Consulta los bloqueos de los profesionales indicados, o de toda la
     * clínica (`profesional_id` nulo), que se cruzan con el intervalo.
     *
     * @param  list<int>  $profesionalIds
     * @return Builder<BloqueoAgenda>
     */
    public function bloqueosQuery(array $profesionalIds, CarbonInterface $inicio, CarbonInterface $fin): Builder
    {
        return BloqueoAgenda::query()
            ->where('inicio', '<', $fin->toDateTimeString())
            ->where('fin', '>', $inicio->toDateTimeString())
            ->where(function (Builder $query) use ($profesionalIds): void {
                $query->whereIn('profesional_id', $profesionalIds)
                    ->orWhereNull('profesional_id');
            });
    }

    /**
     * Indica si algún bloqueo se cruza con el intervalo [inicio, fin).
     *
     * @param  iterable<int, BloqueoAgenda>  $bloqueos
     */
    public function cruzaBloqueo(iterable $bloqueos, CarbonInterface $inicio, CarbonInterface $fin): bool
    {
        foreach ($bloqueos as $bloqueo) {
            if ($bloqueo->inicio->lt($fin) && $bloqueo->fin->gt($inicio)) {
                return true;
            }
        }

        return false;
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
