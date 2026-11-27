<?php

namespace App\Services;

use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class CitaService
{
    /**
     * Separación mínima, en minutos, entre dos citas del mismo profesional.
     */
    private const SEPARACION_CITA_MINUTOS = 30;

    /**
     * Separación, en minutos, respecto a cirugías o a citas que incluyen cirugía.
     */
    private const SEPARACION_QUIRURGICA_MINUTOS = 90;

    /**
     * Ventana hacia atrás para preseleccionar cirugías: duración máxima de una
     * cirugía (720 min) más la separación quirúrgica.
     */
    private const VENTANA_BUSQUEDA_CIRUGIAS_MINUTOS = 810;

    /**
     * Paso, en minutos, entre las horas de inicio sugeridas por
     * `horariosDisponibles()`. Coincide con `SEPARACION_CITA_MINUTOS`, la
     * separación mínima vigente entre citas.
     */
    public const INTERVALO_HORARIOS_MINUTOS = self::SEPARACION_CITA_MINUTOS;

    public function __construct(private DisponibilidadAgendaService $disponibilidadAgendaService) {}

    /**
     * Crea una cita directamente con los datos recibidos.
     *
     * @deprecated No aplica las reglas de agenda/clínicas; usar `schedule()`/`cancel()`/`recordAppointment()`. Se conserva por compatibilidad con pruebas existentes.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Cita
    {
        return Cita::query()->create($data);
    }

    /**
     * Agenda una cita aplicando las reglas de agenda dentro de una transacción
     * que bloquea al profesional y a la mascota.
     *
     * - Disponibilidad del profesional (estado, jornada y bloqueos) mediante
     *   `DisponibilidadAgendaService`.
     * - Separación respecto a cirugías (90 min) y a otras citas del
     *   profesional (30 min, o 90 si la cita existente incluye cirugía).
     * - Solapamiento por mascota (R4): compara solo citas contra citas; las
     *   cirugías u hospitalizaciones de la mascota no se consideran, por
     *   decisión del usuario.
     * - Recargo del 30 % cuando la cita inicia antes de las 08:00, termina
     *   después de las 20:00 o cruza la medianoche. Aplica también cuando la
     *   clínica opera las 24 horas (`clinica.opera_24_horas`), como recargo
     *   nocturno/fuera de horario.
     * - Mascota activa: el bloqueo de la mascota exige `estado = activo` y que
     *   no esté eliminada (el *global scope* de `SoftDeletes` la excluye).
     * - Pertenencia: dentro de la transacción, tras bloquear la mascota, se
     *   comprueba que el propietario siga activo y vinculado (vínculo activo)
     *   a la mascota.
     *
     * @param  Collection<int, Servicio>  $servicios
     *
     * @throws ValidationException
     */
    public function schedule(
        Mascota $mascota,
        Propietario $propietario,
        Profesional $profesional,
        Collection $servicios,
        CarbonImmutable $inicio,
        bool $urgente,
        ?string $motivo,
        int $userId,
        ?string $observaciones = null,
    ): Cita {
        $fin = $inicio->addMinutes($this->duracionAgendable($servicios));

        return DB::transaction(function () use (
            $mascota,
            $propietario,
            $profesional,
            $servicios,
            $inicio,
            $fin,
            $urgente,
            $motivo,
            $userId,
            $observaciones,
        ): Cita {
            $profesionalBloqueado = Profesional::query()
                ->whereKey($profesional->id)
                ->lockForUpdate()
                ->firstOrFail();

            $mascotaActiva = Mascota::query()
                ->whereKey($mascota->id)
                ->where('estado', 'activo')
                ->lockForUpdate()
                ->first(['id']);

            if ($mascotaActiva === null) {
                throw ValidationException::withMessages([
                    'mascota_id' => 'La mascota seleccionada ya no está activa.',
                ]);
            }

            $propietarioVinculado = $mascota->propietarios()
                ->whereKey($propietario->id)
                ->where('propietarios.estado', 'activo')
                ->wherePivot('estado', 'activo')
                ->exists();

            if (! $propietarioVinculado) {
                throw ValidationException::withMessages([
                    'propietario_id' => 'El propietario seleccionado no está vinculado a esta mascota.',
                ]);
            }

            $this->disponibilidadAgendaService->ensureAvailable(
                [$profesionalBloqueado],
                $inicio,
                $fin,
                'inicio',
            );

            $cirugiasCercanas = $this->cirugiasCercanasQuery($profesional->id, $inicio, $fin)->get();

            if ($this->cruzaCirugia($cirugiasCercanas, $inicio, $fin)) {
                throw ValidationException::withMessages([
                    'inicio' => 'El profesional tiene una cirugía programada en ese horario.',
                ]);
            }

            $citasCercanas = $this->citasCercanasDelProfesionalQuery($profesional->id, $inicio, $fin)->get();

            if ($this->incumpleSeparacionEntreCitas($citasCercanas, $inicio, $fin)) {
                throw ValidationException::withMessages([
                    'inicio' => 'El profesional necesita más tiempo de separación respecto a otra cita.',
                ]);
            }

            $citasDeMascota = $this->citasDeMascotaQuery($mascota->id, $inicio, $fin)->get(['inicio', 'fin']);

            if ($this->seSolapaConCitas($citasDeMascota, $inicio, $fin)) {
                throw ValidationException::withMessages([
                    'mascota_id' => 'La mascota ya tiene una cita que se cruza con ese horario.',
                ]);
            }

            $recargoFueraDeHorario = $inicio->format('H:i') < '08:00'
                || $fin->format('H:i') > '20:00'
                || ! $inicio->isSameDay($fin);

            $cita = Cita::query()->create([
                'folio' => 'CIT-'.Str::upper((string) Str::ulid()),
                'mascota_id' => $mascota->id,
                'propietario_id' => $propietario->id,
                'profesional_id' => $profesional->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'estado' => 'pendiente',
                'urgente' => $urgente,
                'motivo' => $motivo,
                'observaciones' => $observaciones,
                'creado_por' => $userId,
            ]);

            $cita->servicios()->attach($servicios->mapWithKeys(
                fn (Servicio $servicio): array => [
                    $servicio->id => [
                        'precio' => $recargoFueraDeHorario
                            ? round((float) $servicio->precio * 1.3, 2)
                            : $servicio->precio,
                        'duracion_minutos' => $servicio->duracion_minutos,
                    ],
                ],
            )->all());

            return $cita->load(['mascota', 'propietario', 'profesional', 'servicios.categoria']);
        }, attempts: 3);
    }

    public function findById(int $id): ?Cita
    {
        return Cita::query()->find($id);
    }

    /**
     * @return Collection<int, Cita>
     */
    public function listForMascota(Mascota $mascota): Collection
    {
        return $mascota->citas()->orderBy('inicio')->get();
    }

    /**
     * @return Collection<int, Cita>
     */
    public function listForProfesional(Profesional $profesional): Collection
    {
        return $profesional->citas()->orderBy('inicio')->get();
    }

    /**
     * @return Collection<int, Cita>
     */
    public function listForOwner(Propietario $propietario): Collection
    {
        return $propietario->citas()->orderBy('inicio')->get();
    }

    /**
     * Actualiza atributos de la cita que no afectan a la agenda (por ejemplo,
     * `estado`).
     *
     * @deprecated No aplica las reglas de agenda/clínicas; usar `schedule()`/`cancel()`/`recordAppointment()`. Se conserva por compatibilidad con pruebas existentes.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws InvalidArgumentException Si se intenta cambiar el horario, el profesional o la mascota.
     */
    public function update(Cita $cita, array $data): Cita
    {
        if (array_intersect_key($data, array_flip(['inicio', 'fin', 'profesional_id', 'mascota_id'])) !== []) {
            throw new InvalidArgumentException('Usa schedule() para cambiar el horario, el profesional o la mascota de una cita.');
        }

        $cita->update($data);

        return $cita->fresh();
    }

    /**
     * Cancela la cita bloqueando su fila, de modo que dos solicitudes
     * concurrentes no puedan cancelar una cita que ya cambió de estado.
     *
     * @throws ValidationException
     */
    public function cancel(Cita $cita): Cita
    {
        DB::transaction(function () use ($cita): void {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($citaBloqueada->estado, ['pendiente', 'confirmada'], true)) {
                throw ValidationException::withMessages([
                    'cita' => 'Solo se pueden cancelar citas pendientes o confirmadas.',
                ]);
            }

            $citaBloqueada->update(['estado' => 'cancelada']);
        }, attempts: 3);

        return $cita->refresh();
    }

    /**
     * Calcula las horas de inicio sugeridas para agendar una cita en `$fecha`.
     *
     * Evalúa cada candidato (cada `INTERVALO_HORARIOS_MINUTOS` desde las
     * 00:00 hasta la última hora de inicio del día) con las mismas reglas que
     * `schedule()`: disponibilidad del profesional (estado, jornada, bloqueos y
     * `clinica.opera_24_horas`), separación con cirugías y con otras citas del
     * profesional y, si se indica `$mascotaId`, solapamiento con otras citas
     * de la mascota. Si `$fecha` es hoy, se omiten las horas ya pasadas.
     *
     * Los datos del día se cargan una sola vez y los candidatos se evalúan en
     * memoria, sin `lockForUpdate()`: el resultado es informativo y
     * `schedule()` sigue siendo la autoridad final dentro de su transacción.
     *
     * `$mascotaId` no se liga a un propietario: los roles autorizados en la
     * ruta (Administrador y Recepcionista) ya ven toda la agenda, por lo que
     * la consulta no revela nada que no puedan ver. Si este cálculo se abre a
     * otro rol (por ejemplo, Propietario), debe exigirse `propietario_id` y
     * comprobar el vínculo activo mascota-propietario como hace `schedule()`.
     *
     * @param  Collection<int, Servicio>  $servicios  Servicios con `categoria` precargada.
     * @return array{fecha: string, duracion_minutos: int, intervalo_minutos: int, horarios: list<string>}
     *
     * @throws ValidationException Si los servicios no se pueden agendar (mismas reglas que `schedule()`).
     */
    public function horariosDisponibles(
        Profesional $profesional,
        Collection $servicios,
        CarbonImmutable $fecha,
        ?int $mascotaId = null,
    ): array {
        $duracion = $this->duracionAgendable($servicios);
        $inicioDelDia = $fecha->startOfDay();
        $ultimoInicio = $inicioDelDia->addDay()->subMinutes(self::INTERVALO_HORARIOS_MINUTOS);
        $finDeVentana = $ultimoInicio->addMinutes($duracion);
        $ahora = CarbonImmutable::now();

        $horarios = $this->disponibilidadAgendaService
            ->horariosActivosPorProfesional([$profesional->id])
            ->get($profesional->id, []);
        $bloqueos = $this->disponibilidadAgendaService
            ->bloqueosQuery([$profesional->id], $inicioDelDia, $finDeVentana)
            ->get(['inicio', 'fin']);
        $cirugias = $this->cirugiasCercanasQuery($profesional->id, $inicioDelDia, $finDeVentana)->get();
        $citasDelProfesional = $this->citasCercanasDelProfesionalQuery($profesional->id, $inicioDelDia, $finDeVentana)->get();
        $citasDeMascota = $mascotaId === null
            ? []
            : $this->citasDeMascotaQuery($mascotaId, $inicioDelDia, $finDeVentana)->get(['inicio', 'fin']);

        $disponibles = [];

        for ($inicio = $inicioDelDia; $inicio->lte($ultimoInicio); $inicio = $inicio->addMinutes(self::INTERVALO_HORARIOS_MINUTOS)) {
            $fin = $inicio->addMinutes($duracion);

            if (
                $inicio->lt($ahora)
                || ! $this->disponibilidadAgendaService->intervaloDisponible($profesional, $inicio, $fin, $horarios, $bloqueos)
                || $this->cruzaCirugia($cirugias, $inicio, $fin)
                || $this->incumpleSeparacionEntreCitas($citasDelProfesional, $inicio, $fin)
                || $this->seSolapaConCitas($citasDeMascota, $inicio, $fin)
            ) {
                continue;
            }

            $disponibles[] = $inicio->format('H:i');
        }

        return [
            'fecha' => $inicioDelDia->format('Y-m-d'),
            'duracion_minutos' => $duracion,
            'intervalo_minutos' => self::INTERVALO_HORARIOS_MINUTOS,
            'horarios' => $disponibles,
        ];
    }

    /**
     * Comprueba que los servicios se puedan agendar como cita y devuelve su
     * duración total en minutos.
     *
     * @param  Collection<int, Servicio>  $servicios  Servicios con `categoria` precargada.
     *
     * @throws ValidationException Sin servicios, con duración no válida o con servicios quirúrgicos.
     */
    private function duracionAgendable(Collection $servicios): int
    {
        if ($servicios->isEmpty()) {
            throw ValidationException::withMessages([
                'servicios' => 'Selecciona al menos un servicio.',
            ]);
        }

        $duracion = (int) $servicios->sum('duracion_minutos');

        if ($duracion < 1) {
            throw ValidationException::withMessages([
                'servicios' => 'Los servicios seleccionados no tienen una duración válida.',
            ]);
        }

        if ($this->includesSurgery($servicios)) {
            throw ValidationException::withMessages([
                'servicios' => 'Los procedimientos quirúrgicos deben programarse desde el módulo de quirófano para registrar el consentimiento y reservar el espacio.',
            ]);
        }

        return $duracion;
    }

    /**
     * Preselecciona las cirugías programadas del profesional (como cirujano o
     * anestesiólogo) que podrían quedar a menos de la separación quirúrgica
     * del intervalo; la decisión final la toma `cruzaCirugia()`.
     *
     * @return Builder<Cirugia>
     */
    private function cirugiasCercanasQuery(int $profesionalId, CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return Cirugia::query()
            ->where('estado', 'programada')
            ->whereBetween('programada_at', [
                $inicio->subMinutes(self::VENTANA_BUSQUEDA_CIRUGIAS_MINUTOS),
                $fin->addMinutes(self::SEPARACION_QUIRURGICA_MINUTOS),
            ])
            ->where(function (Builder $query) use ($profesionalId): void {
                $query->where('cirujano_id', $profesionalId)
                    ->orWhere('anestesiologo_id', $profesionalId);
            });
    }

    /**
     * Indica si alguna cirugía queda a menos de la separación quirúrgica del
     * intervalo [inicio, fin).
     *
     * @param  iterable<int, Cirugia>  $cirugias
     */
    private function cruzaCirugia(iterable $cirugias, CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        foreach ($cirugias as $cirugia) {
            $inicioCirugia = CarbonImmutable::instance($cirugia->programada_at);
            $finCirugia = $inicioCirugia->addMinutes($cirugia->duracion_minutos);

            if (
                $inicioCirugia->lt($fin->addMinutes(self::SEPARACION_QUIRURGICA_MINUTOS))
                && $finCirugia->gt($inicio->subMinutes(self::SEPARACION_QUIRURGICA_MINUTOS))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Consulta las citas no canceladas del profesional que podrían quedar a
     * menos de la separación máxima del intervalo, con sus servicios y
     * categorías precargados para `incumpleSeparacionEntreCitas()`.
     *
     * @return Builder<Cita>
     */
    private function citasCercanasDelProfesionalQuery(int $profesionalId, CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return Cita::query()
            ->where('profesional_id', $profesionalId)
            ->where('estado', '!=', 'cancelada')
            ->where('inicio', '<', $fin->addMinutes(self::SEPARACION_QUIRURGICA_MINUTOS)->toDateTimeString())
            ->where('fin', '>', $inicio->subMinutes(self::SEPARACION_QUIRURGICA_MINUTOS)->toDateTimeString())
            ->with('servicios.categoria');
    }

    /**
     * Indica si alguna cita queda a menos de la separación exigida respecto
     * al intervalo: `SEPARACION_CITA_MINUTOS`, o `SEPARACION_QUIRURGICA_MINUTOS`
     * si la cita existente incluye cirugía.
     *
     * @param  iterable<int, Cita>  $citas  Citas con `servicios.categoria` precargado.
     */
    private function incumpleSeparacionEntreCitas(iterable $citas, CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        foreach ($citas as $citaExistente) {
            $separacion = $this->includesSurgery($citaExistente->servicios)
                ? self::SEPARACION_QUIRURGICA_MINUTOS
                : self::SEPARACION_CITA_MINUTOS;

            if (
                $citaExistente->inicio->lt($fin->addMinutes($separacion))
                && $citaExistente->fin->gt($inicio->subMinutes($separacion))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Consulta las citas no canceladas de la mascota que se cruzan con el
     * intervalo (R4: solo citas contra citas).
     *
     * @return Builder<Cita>
     */
    private function citasDeMascotaQuery(int $mascotaId, CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return Cita::query()
            ->where('mascota_id', $mascotaId)
            ->where('estado', '!=', 'cancelada')
            ->where('inicio', '<', $fin->toDateTimeString())
            ->where('fin', '>', $inicio->toDateTimeString());
    }

    /**
     * Indica si alguna cita se cruza con el intervalo [inicio, fin).
     *
     * @param  iterable<int, Cita>  $citas
     */
    private function seSolapaConCitas(iterable $citas, CarbonImmutable $inicio, CarbonImmutable $fin): bool
    {
        foreach ($citas as $cita) {
            if ($cita->inicio->lt($fin) && $cita->fin->gt($inicio)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Indica si alguno de los servicios es quirúrgico (`Servicio::esQuirurgico()`).
     *
     * @param  Collection<int, Servicio>  $servicios  Servicios con `categoria` precargada.
     */
    private function includesSurgery(Collection $servicios): bool
    {
        return $servicios->contains(fn (Servicio $servicio): bool => $servicio->esQuirurgico());
    }
}
