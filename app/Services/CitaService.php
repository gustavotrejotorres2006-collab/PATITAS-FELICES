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

        $fin = $inicio->addMinutes($duracion);

        if ($this->includesSurgery($servicios)) {
            throw ValidationException::withMessages([
                'servicios' => 'Los procedimientos quirúrgicos deben programarse desde el módulo de quirófano para registrar el consentimiento y reservar el espacio.',
            ]);
        }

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

            $cirugiasCercanas = Cirugia::query()
                ->where('estado', 'programada')
                ->whereBetween('programada_at', [
                    $inicio->subMinutes(810),
                    $fin->addMinutes(90),
                ])
                ->where(function (Builder $query) use ($profesional): void {
                    $query->where('cirujano_id', $profesional->id)
                        ->orWhere('anestesiologo_id', $profesional->id);
                })
                ->get();

            foreach ($cirugiasCercanas as $cirugia) {
                $inicioCirugia = CarbonImmutable::instance($cirugia->programada_at);
                $finCirugia = $inicioCirugia->addMinutes($cirugia->duracion_minutos);

                if (
                    $inicioCirugia->lt($fin->addMinutes(90))
                    && $finCirugia->gt($inicio->subMinutes(90))
                ) {
                    throw ValidationException::withMessages([
                        'inicio' => 'El profesional tiene una cirugía programada en ese horario.',
                    ]);
                }
            }

            $citasCercanas = Cita::query()
                ->where('profesional_id', $profesional->id)
                ->where('estado', '!=', 'cancelada')
                ->where('inicio', '<', $fin->addMinutes(90)->toDateTimeString())
                ->where('fin', '>', $inicio->subMinutes(90)->toDateTimeString())
                ->with('servicios.categoria')
                ->get();

            foreach ($citasCercanas as $citaExistente) {
                $separacion = $this->includesSurgery($citaExistente->servicios)
                    ? 90
                    : 30;

                if (
                    $citaExistente->inicio->lt($fin->addMinutes($separacion))
                    && $citaExistente->fin->gt($inicio->subMinutes($separacion))
                ) {
                    throw ValidationException::withMessages([
                        'inicio' => 'El profesional necesita más tiempo de separación respecto a otra cita.',
                    ]);
                }
            }

            $mascotaTieneCitaSolapada = Cita::query()
                ->where('mascota_id', $mascota->id)
                ->where('estado', '!=', 'cancelada')
                ->where('inicio', '<', $fin->toDateTimeString())
                ->where('fin', '>', $inicio->toDateTimeString())
                ->exists();

            if ($mascotaTieneCitaSolapada) {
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
     * @param  Collection<int, Servicio>  $servicios
     */
    private function includesSurgery(Collection $servicios): bool
    {
        return $servicios->contains(function (Servicio $servicio): bool {
            $categoria = Str::ascii(Str::lower($servicio->categoria?->nombre ?? ''));

            return Str::contains($categoria, 'cirug');
        });
    }
}
