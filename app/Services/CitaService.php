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
     * Máximo de registros que devuelven los listados auxiliares sin
     * paginación, para que no carguen tablas completas en memoria.
     */
    public const LIMITE_LISTADO = 500;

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

    public function __construct(
        private DisponibilidadAgendaService $disponibilidadAgendaService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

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
     * Regla «bloquear antes de leer»: las dos primeras sentencias de la
     * transacción son los `lockForUpdate()` del profesional y de la mascota
     * (en ese orden). Con REPEATABLE READ, InnoDB fija la instantánea en la
     * primera lectura sin bloqueo; si esta ocurriera antes de esperar un
     * candado, las comprobaciones de agenda no verían lo que confirmó quien lo
     * tenía. Por eso ninguna lectura sin bloqueo los precede (la conexión usa
     * además READ COMMITTED, `config/database.php`).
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
        string $estado = 'pendiente',
        ?CarbonImmutable $retenidaHasta = null,
    ): Cita {
        $this->liberarRetencionesVencidasFueraDeTransaccion();

        if (
            ! in_array($estado, ['pendiente', 'pendiente_pago'], true)
            || ($estado === 'pendiente_pago' && ($retenidaHasta === null || $retenidaHasta->lte(now())))
            || ($estado === 'pendiente' && $retenidaHasta !== null)
        ) {
            throw new InvalidArgumentException('El estado o la retención de la cita no son válidos.');
        }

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
            $estado,
            $retenidaHasta,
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

            $this->ensurePropietarioVinculado($mascota->id, $propietario->id, 'propietario_id');

            $this->ensureAgendable($profesionalBloqueado, $mascota->id, $inicio, $fin);

            $cita = Cita::query()->create([
                'folio' => 'CIT-'.Str::upper((string) Str::ulid()),
                'mascota_id' => $mascota->id,
                'propietario_id' => $propietario->id,
                'profesional_id' => $profesional->id,
                'inicio' => $inicio,
                'fin' => $fin,
                'retenida_hasta' => $retenidaHasta,
                'estado' => $estado,
                'urgente' => $urgente,
                'motivo' => $motivo,
                'observaciones' => $observaciones,
                'creado_por' => $userId,
            ]);

            $cita->servicios()->attach($this->preciosConRecargo($servicios, $inicio, $fin));

            return $cita->load(['mascota', 'propietario', 'profesional', 'servicios.categoria']);
        }, attempts: 3);
    }

    /**
     * Cambia a expirada la retención de las citas sin pago vigente.
     *
     * @return int Número de retenciones liberadas.
     */
    public function liberarRetencionesVencidas(): int
    {
        return DB::transaction(function (): int {
            $citas = Cita::query()
                ->where('estado', 'pendiente_pago')
                ->whereNotNull('retenida_hasta')
                ->where('retenida_hasta', '<=', now())
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($citas as $cita) {
                $cita->update([
                    'estado' => 'expirada',
                    'retenida_hasta' => null,
                ]);

                $this->auditoriaService->registrar(
                    'cita_retencion_expirada',
                    'cita',
                    $cita->id,
                    ['estado' => 'pendiente_pago'],
                    ['estado' => 'expirada'],
                    null,
                    null,
                    null,
                );
            }

            return $citas->count();
        }, attempts: 3);
    }

    /**
     * Libera las retenciones vencidas sin hacerlo dentro de una transacción
     * abierta por quien llama.
     *
     * Fuera de una transacción la liberación ocurre de inmediato. Si
     * `schedule()` u `horariosDisponibles()` se invocan dentro de otra
     * transacción (por ejemplo, `AnticipoCitaService::agendar()`), la liberación
     * se difiere hasta después del commit externo: así no se toman los bloqueos
     * de todas las citas vencidas mientras la transacción externa conserva los
     * de la cuenta, el profesional o la mascota, orden que podía provocar un
     * deadlock con `confirmarPorPago()`. Si la transacción externa se revierte,
     * la liberación se descarta y la realizará la siguiente consulta o el
     * comando `pagos:liberar-vencidas`. Diferirla no altera la disponibilidad:
     * `Cita::ocupaAgenda()` ya ignora las retenciones vencidas.
     */
    private function liberarRetencionesVencidasFueraDeTransaccion(): void
    {
        DB::afterCommit(function (): void {
            $this->liberarRetencionesVencidas();
        });
    }

    /**
     * Confirma una cita retenida si el horario sigue disponible al aprobarse
     * el pago. Devuelve false cuando no se puede atender la confirmación.
     */
    public function confirmarPorPago(Cita $cita): bool
    {
        $citaId = (int) $cita->getKey();
        $profesionalId = $cita->profesional_id === null ? null : (int) $cita->profesional_id;
        $mascotaId = (int) $cita->mascota_id;

        if ($profesionalId === null) {
            return false;
        }

        return DB::transaction(function () use ($citaId, $profesionalId, $mascotaId): bool {
            $profesional = Profesional::query()
                ->whereKey($profesionalId)
                ->lockForUpdate()
                ->first();

            $mascota = Mascota::query()
                ->whereKey($mascotaId)
                ->where('estado', 'activo')
                ->lockForUpdate()
                ->first();

            $citaBloqueada = Cita::query()
                ->whereKey($citaId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($citaBloqueada->profesional_id !== $profesionalId || $citaBloqueada->mascota_id !== $mascotaId) {
                return false;
            }

            if ($citaBloqueada->estado === 'confirmada') {
                return true;
            }

            if (! in_array($citaBloqueada->estado, ['pendiente_pago', 'expirada'], true)) {
                return false;
            }

            $estadoAnterior = $citaBloqueada->estado;

            try {
                if (
                    $profesional === null
                    || $mascota === null
                    || $citaBloqueada->inicio->lte(now())
                ) {
                    throw ValidationException::withMessages([
                        'cita' => 'El horario retenido ya no se puede confirmar.',
                    ]);
                }

                $this->ensurePropietarioVinculado(
                    $citaBloqueada->mascota_id,
                    $citaBloqueada->propietario_id,
                    'cita',
                );
                $this->ensureAgendable(
                    $profesional,
                    $mascota->id,
                    CarbonImmutable::instance($citaBloqueada->inicio),
                    CarbonImmutable::instance($citaBloqueada->fin),
                    excluirCitaId: $citaBloqueada->id,
                );
            } catch (ValidationException) {
                if ($citaBloqueada->estado === 'pendiente_pago') {
                    $estadoAnterior = $citaBloqueada->estado;

                    $citaBloqueada->update([
                        'estado' => 'expirada',
                        'retenida_hasta' => null,
                    ]);

                    $this->auditoriaService->registrar(
                        'cita_expirada_pago_tardio',
                        'cita',
                        $citaBloqueada->id,
                        ['estado' => 'pendiente_pago'],
                        ['estado' => 'expirada'],
                        null,
                        null,
                        null,
                    );
                }

                return false;
            }

            $citaBloqueada->update([
                'estado' => 'confirmada',
                'retenida_hasta' => null,
                'confirmado_por' => null,
                'confirmado_at' => now(),
            ]);

            $this->auditoriaService->registrar(
                'cita_confirmada_pago',
                'cita',
                $citaBloqueada->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'confirmada'],
                null,
                null,
                null,
            );

            return true;
        }, attempts: 3);
    }

    /**
     * Libera una cita retenida cuando Mercado Pago rechaza o cancela el pago.
     */
    public function expirarPorPagoRechazado(Cita $cita): void
    {
        DB::transaction(function () use ($cita): void {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($citaBloqueada->estado !== 'pendiente_pago') {
                return;
            }

            $citaBloqueada->update([
                'estado' => 'expirada',
                'retenida_hasta' => null,
            ]);

            $this->auditoriaService->registrar(
                'cita_pago_rechazado',
                'cita',
                $citaBloqueada->id,
                ['estado' => 'pendiente_pago'],
                ['estado' => 'expirada'],
                null,
                null,
                null,
            );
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
        return $mascota->citas()->orderBy('inicio')->limit(self::LIMITE_LISTADO)->get();
    }

    /**
     * @return Collection<int, Cita>
     */
    public function listForProfesional(Profesional $profesional): Collection
    {
        return $profesional->citas()->orderBy('inicio')->limit(self::LIMITE_LISTADO)->get();
    }

    /**
     * @return Collection<int, Cita>
     */
    public function listForOwner(Propietario $propietario): Collection
    {
        return $propietario->citas()->orderBy('inicio')->limit(self::LIMITE_LISTADO)->get();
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
     * concurrentes no puedan cancelar una cita que ya cambió de estado, y
     * registra `cita_cancelada` con el estado anterior y el nuevo (sin datos
     * personales).
     *
     * @throws ValidationException
     */
    public function cancel(Cita $cita, ?int $userId = null, ?string $ip = null, ?string $userAgent = null): Cita
    {
        DB::transaction(function () use ($cita, $userId, $ip, $userAgent): void {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($citaBloqueada->estado, ['pendiente', 'confirmada'], true)) {
                throw ValidationException::withMessages([
                    'cita' => 'Solo se pueden cancelar citas pendientes o confirmadas.',
                ]);
            }

            $estadoAnterior = $citaBloqueada->estado;

            $citaBloqueada->update(['estado' => 'cancelada']);

            $this->auditoriaService->registrar(
                'cita_cancelada',
                'cita',
                $citaBloqueada->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'cancelada'],
                $userId,
                $ip,
                $userAgent,
            );
        }, attempts: 3);

        return $cita->refresh();
    }

    /**
     * Reprograma una cita abierta a un nuevo inicio y, si se indica, a otro
     * profesional, con las mismas reglas de agenda que `schedule()`.
     *
     * - Bloquea en orden cita → profesional destino → mascota; respeta el
     *   orden relativo profesional → mascota de `schedule()` para no provocar
     *   interbloqueos entre ambos flujos.
     * - Regla «bloquear antes de leer»: los tres `lockForUpdate()` son las
     *   primeras sentencias de la transacción y las comprobaciones (con sus
     *   mensajes y en el mismo orden) se hacen después. Con REPEATABLE READ,
     *   InnoDB fija la instantánea en la primera lectura sin bloqueo; si esta
     *   ocurriera antes de esperar un candado, la validación de agenda no
     *   vería lo que confirmó quien lo tenía (la conexión usa además READ
     *   COMMITTED, `config/database.php`).
     * - Exige que la cita siga pendiente o confirmada y sin atención. Se
     *   permite reprogramar una cita cuyo horario ya pasó (por ejemplo, una
     *   pendiente sin resolver), pero el nuevo inicio debe ser actual o futuro.
     * - Exige que la mascota siga activa y que el propietario de la cita siga
     *   activo y vinculado (vínculo activo) a ella, como `schedule()`.
     * - Recarga los servicios de la cita (incluidos los eliminados) con su
     *   categoría; si alguno ya no está activo, pide cancelar la cita y
     *   agendar una nueva, porque no puede recalcularse con el catálogo vigente.
     * - Recalcula la duración y los precios (con el recargo fuera de horario
     *   del nuevo horario) y valida la agenda excluyendo la propia cita, de
     *   modo que una franja contigua o superpuesta a la actual no choca
     *   consigo misma.
     * - Una cita confirmada vuelve a `pendiente` y pierde su confirmación: el
     *   nuevo horario debe confirmarse de nuevo con el cliente.
     * - Registra `cita_reprogramada` con el horario, profesional, total y
     *   estado anteriores y nuevos, más `motivo_registrado` (si se indicó un
     *   motivo); el texto libre del motivo no se guarda en la auditoría.
     *
     * `update()` sigue prohibiendo cambiar el horario: este es el único punto
     * de entrada para hacerlo.
     *
     * @throws ValidationException
     */
    public function reschedule(
        Cita $cita,
        Profesional $profesional,
        CarbonImmutable $inicio,
        int $userId,
        ?string $motivo = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cita {
        return DB::transaction(function () use ($cita, $profesional, $inicio, $userId, $motivo, $ip, $userAgent): Cita {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $profesionalBloqueado = Profesional::query()
                ->whereKey($profesional->id)
                ->lockForUpdate()
                ->firstOrFail();

            $mascotaBloqueada = Mascota::query()
                ->whereKey($citaBloqueada->mascota_id)
                ->lockForUpdate()
                ->first(['id', 'estado']);

            if (! $citaBloqueada->estaAbierta()) {
                throw ValidationException::withMessages([
                    'cita' => 'Solo se pueden reprogramar citas pendientes o confirmadas.',
                ]);
            }

            if ($citaBloqueada->atenciones()->exists()) {
                throw ValidationException::withMessages([
                    'cita' => 'La cita ya tiene una atención registrada y no se puede reprogramar.',
                ]);
            }

            if ($inicio->lt(CarbonImmutable::now()->startOfMinute())) {
                throw ValidationException::withMessages([
                    'inicio' => 'La nueva fecha y hora de la cita deben ser actuales o futuras.',
                ]);
            }

            if ($mascotaBloqueada?->estado !== 'activo') {
                throw ValidationException::withMessages([
                    'cita' => 'La mascota de la cita ya no está activa.',
                ]);
            }

            $this->ensurePropietarioVinculado($citaBloqueada->mascota_id, $citaBloqueada->propietario_id, 'cita');

            /** @var Collection<int, Servicio> $servicios */
            $servicios = $citaBloqueada->servicios()
                ->withTrashed()
                ->with('categoria')
                ->get();

            if ($servicios->isEmpty()) {
                throw ValidationException::withMessages([
                    'cita' => 'La cita no tiene servicios registrados. Cancélala y agenda una nueva.',
                ]);
            }

            if ($servicios->contains(fn (Servicio $servicio): bool => $servicio->trashed() || ! $servicio->activo)) {
                throw ValidationException::withMessages([
                    'cita' => 'Uno o más servicios de la cita ya no están disponibles. Cancela esta cita y agenda una nueva.',
                ]);
            }

            $fin = $inicio->addMinutes($this->duracionAgendable($servicios));

            $this->ensureAgendable($profesionalBloqueado, $citaBloqueada->mascota_id, $inicio, $fin, excluirCitaId: $citaBloqueada->id);

            $precios = $this->preciosConRecargo($servicios, $inicio, $fin);

            $anteriores = [
                'inicio' => $citaBloqueada->inicio->toDateTimeString(),
                'fin' => $citaBloqueada->fin->toDateTimeString(),
                'profesional_id' => $citaBloqueada->profesional_id,
                'total' => $this->totalDePrecios($servicios->map(fn (Servicio $servicio): mixed => $servicio->pivot->precio)->all()),
                'estado' => $citaBloqueada->estado,
            ];

            $cambios = [
                'inicio' => $inicio,
                'fin' => $fin,
                'profesional_id' => $profesionalBloqueado->id,
            ];

            if ($citaBloqueada->estado === 'confirmada') {
                $cambios += [
                    'estado' => 'pendiente',
                    'confirmado_por' => null,
                    'confirmado_at' => null,
                ];
            }

            $citaBloqueada->update($cambios);
            $citaBloqueada->servicios()->sync($precios);

            $this->auditoriaService->registrar(
                'cita_reprogramada',
                'cita',
                $citaBloqueada->id,
                $anteriores,
                [
                    'inicio' => $inicio->toDateTimeString(),
                    'fin' => $fin->toDateTimeString(),
                    'profesional_id' => $profesionalBloqueado->id,
                    'total' => $this->totalDePrecios(array_column($precios, 'precio')),
                    'estado' => $citaBloqueada->estado,
                    'motivo_registrado' => $motivo !== null && trim($motivo) !== '',
                ],
                $userId,
                $ip,
                $userAgent,
            );

            return $citaBloqueada->load(['mascota', 'propietario', 'profesional', 'servicios.categoria']);
        }, attempts: 3);
    }

    /**
     * Confirma una cita pendiente cuyo inicio aún no llega y que no tiene
     * atención, registrando quién y cuándo la confirmó (`cita_confirmada`).
     *
     * @throws ValidationException
     */
    public function confirm(Cita $cita, int $userId, ?string $ip = null, ?string $userAgent = null): Cita
    {
        return DB::transaction(function () use ($cita, $userId, $ip, $userAgent): Cita {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($citaBloqueada->estado !== 'pendiente') {
                throw ValidationException::withMessages([
                    'cita' => 'Solo se pueden confirmar citas pendientes.',
                ]);
            }

            if ($citaBloqueada->inicio->lte(now())) {
                throw ValidationException::withMessages([
                    'cita' => 'No se puede confirmar una cita cuya hora de inicio ya pasó.',
                ]);
            }

            if ($citaBloqueada->atenciones()->exists()) {
                throw ValidationException::withMessages([
                    'cita' => 'La cita ya tiene una atención registrada.',
                ]);
            }

            $citaBloqueada->update([
                'estado' => 'confirmada',
                'confirmado_por' => $userId,
                'confirmado_at' => now(),
            ]);

            $this->auditoriaService->registrar(
                'cita_confirmada',
                'cita',
                $citaBloqueada->id,
                ['estado' => 'pendiente'],
                ['estado' => 'confirmada'],
                $userId,
                $ip,
                $userAgent,
            );

            return $citaBloqueada;
        }, attempts: 3);
    }

    /**
     * Marca como inasistencia (`no_asistio`) una cita abierta cuyo inicio ya
     * llegó y que no tiene atención, y registra `cita_no_asistio`. Es
     * irreversible: la cita deja de ocupar la agenda
     * (`Cita::ESTADOS_SIN_OCUPACION`) y ya no puede atenderse, confirmarse,
     * reprogramarse ni cancelarse.
     *
     * @throws ValidationException
     */
    public function markNoShow(Cita $cita, int $userId, ?string $ip = null, ?string $userAgent = null): Cita
    {
        return DB::transaction(function () use ($cita, $userId, $ip, $userAgent): Cita {
            $citaBloqueada = Cita::query()
                ->whereKey($cita->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if (! $citaBloqueada->estaAbierta()) {
                throw ValidationException::withMessages([
                    'cita' => 'Solo se puede marcar la inasistencia de citas pendientes o confirmadas.',
                ]);
            }

            if ($citaBloqueada->inicio->gt(now())) {
                throw ValidationException::withMessages([
                    'cita' => 'La inasistencia solo puede marcarse a partir de la hora de inicio de la cita.',
                ]);
            }

            if ($citaBloqueada->atenciones()->exists()) {
                throw ValidationException::withMessages([
                    'cita' => 'La cita ya tiene una atención registrada; no puede marcarse como inasistencia.',
                ]);
            }

            $estadoAnterior = $citaBloqueada->estado;

            $citaBloqueada->update(['estado' => 'no_asistio']);

            $this->auditoriaService->registrar(
                'cita_no_asistio',
                'cita',
                $citaBloqueada->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'no_asistio'],
                $userId,
                $ip,
                $userAgent,
            );

            return $citaBloqueada;
        }, attempts: 3);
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
     * `$excluirCitaId` omite esa cita en las comprobaciones de separación y
     * solapamiento, para sugerir horarios al reprogramarla (`reschedule()`).
     * Solo se omite si la cita es del profesional consultado o de
     * `$mascotaId`; en otro caso se ignora.
     *
     * Los datos del día se cargan una sola vez y los candidatos se evalúan en
     * memoria, sin `lockForUpdate()`: el resultado es informativo y
     * `schedule()` sigue siendo la autoridad final dentro de su transacción.
     *
     * Cuando `$mascotaId` viene del portal de propietarios, el servicio
     * `AnticipoCitaService` comprueba antes que la mascota y su ficha estén
     * vinculadas a la cuenta autenticada. Las rutas de personal conservan el
     * alcance autorizado por rol.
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
        ?int $excluirCitaId = null,
    ): array {
        $this->liberarRetencionesVencidasFueraDeTransaccion();

        $duracion = $this->duracionAgendable($servicios);
        $excluirCitaId = $this->citaExcluible($excluirCitaId, $profesional->id, $mascotaId);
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
        $citasDelProfesional = $this->citasCercanasDelProfesionalQuery($profesional->id, $inicioDelDia, $finDeVentana, $excluirCitaId)->get();
        $citasDeMascota = $mascotaId === null
            ? []
            : $this->citasDeMascotaQuery($mascotaId, $inicioDelDia, $finDeVentana, $excluirCitaId)->get(['inicio', 'fin']);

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
     * Devuelve `$excluirCitaId` solo si esa cita es del profesional o de la
     * mascota consultados; en otro caso, `null`.
     */
    private function citaExcluible(?int $excluirCitaId, int $profesionalId, ?int $mascotaId): ?int
    {
        if ($excluirCitaId === null) {
            return null;
        }

        $perteneceALaConsulta = Cita::query()
            ->whereKey($excluirCitaId)
            ->where(function (Builder $query) use ($profesionalId, $mascotaId): void {
                $query->where('profesional_id', $profesionalId)
                    ->when($mascotaId !== null, fn (Builder $query) => $query->orWhere('mascota_id', $mascotaId));
            })
            ->exists();

        return $perteneceALaConsulta ? $excluirCitaId : null;
    }

    /**
     * Comprueba que el propietario siga activo y vinculado (vínculo activo) a
     * la mascota. Común a `schedule()` y `reschedule()`: debe llamarse dentro
     * de la transacción, con la mascota ya bloqueada.
     *
     * @param  string  $campo  Clave del error de validación.
     *
     * @throws ValidationException
     */
    private function ensurePropietarioVinculado(int $mascotaId, ?int $propietarioId, string $campo): void
    {
        $propietarioVinculado = $propietarioId !== null
            && Propietario::query()
                ->whereKey($propietarioId)
                ->where('estado', 'activo')
                ->whereHas('mascotas', fn (Builder $query) => $query
                    ->whereKey($mascotaId)
                    ->where('mascota_propietario.estado', 'activo'))
                ->exists();

        if (! $propietarioVinculado) {
            throw ValidationException::withMessages([
                $campo => 'El propietario seleccionado no está vinculado a esta mascota.',
            ]);
        }
    }

    /**
     * Fuente única de las reglas de agenda de `schedule()` y `reschedule()`,
     * en este orden y con estos mensajes:
     *
     * 1. Disponibilidad del profesional (estado, jornada y bloqueos) mediante
     *    `DisponibilidadAgendaService::ensureAvailable()`.
     * 2. Separación quirúrgica (90 min) respecto a cirugías programadas.
     * 3. Separación respecto a otras citas del profesional que ocupan la
     *    agenda (30 min, o 90 si la cita existente incluye cirugía).
     * 4. Solapamiento con otras citas de la mascota (R4: solo citas contra citas).
     *
     * Debe llamarse dentro de la transacción, con el profesional y la mascota
     * ya bloqueados. `$excluirCitaId` omite esa cita en los pasos 3 y 4 para
     * que una cita reprogramada no choque consigo misma.
     *
     * @throws ValidationException
     */
    private function ensureAgendable(
        Profesional $profesionalBloqueado,
        int $mascotaId,
        CarbonImmutable $inicio,
        CarbonImmutable $fin,
        ?int $excluirCitaId = null,
    ): void {
        $this->disponibilidadAgendaService->ensureAvailable(
            [$profesionalBloqueado],
            $inicio,
            $fin,
            'inicio',
        );

        $cirugiasCercanas = $this->cirugiasCercanasQuery($profesionalBloqueado->id, $inicio, $fin)->get();

        if ($this->cruzaCirugia($cirugiasCercanas, $inicio, $fin)) {
            throw ValidationException::withMessages([
                'inicio' => 'El profesional tiene una cirugía programada en ese horario.',
            ]);
        }

        $citasCercanas = $this->citasCercanasDelProfesionalQuery($profesionalBloqueado->id, $inicio, $fin, $excluirCitaId)->get();

        if ($this->incumpleSeparacionEntreCitas($citasCercanas, $inicio, $fin)) {
            throw ValidationException::withMessages([
                'inicio' => 'El profesional necesita más tiempo de separación respecto a otra cita.',
            ]);
        }

        $citasDeMascota = $this->citasDeMascotaQuery($mascotaId, $inicio, $fin, $excluirCitaId)->get(['inicio', 'fin']);

        if ($this->seSolapaConCitas($citasDeMascota, $inicio, $fin)) {
            throw ValidationException::withMessages([
                'mascota_id' => 'La mascota ya tiene una cita que se cruza con ese horario.',
            ]);
        }
    }

    /**
     * Datos de `cita_servicios` para los servicios en el horario indicado: el
     * precio vigente de cada servicio, con un recargo del 30 % cuando la cita
     * inicia antes de las 08:00, termina después de las 20:00 o cruza la
     * medianoche, y su duración.
     *
     * @param  Collection<int, Servicio>  $servicios
     * @return array<int, array{precio: mixed, duracion_minutos: int}>
     */
    private function preciosConRecargo(Collection $servicios, CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $recargoFueraDeHorario = $inicio->format('H:i') < '08:00'
            || $fin->format('H:i') > '20:00'
            || ! $inicio->isSameDay($fin);

        return $servicios->mapWithKeys(
            fn (Servicio $servicio): array => [
                $servicio->id => [
                    'precio' => $recargoFueraDeHorario
                        ? round((float) $servicio->precio * 1.3, 2)
                        : $servicio->precio,
                    'duracion_minutos' => $servicio->duracion_minutos,
                ],
            ],
        )->all();
    }

    /**
     * Suma una lista de precios y la devuelve como importe decimal con dos
     * decimales (por ejemplo, `"350.00"`), el mismo formato de las columnas
     * de precio, para que la auditoría no dependa de cómo JSON codifica los
     * números de punto flotante.
     *
     * @param  array<int, mixed>  $precios
     */
    private function totalDePrecios(array $precios): string
    {
        return number_format(array_sum(array_map(fn (mixed $precio): float => (float) $precio, $precios)), 2, '.', '');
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
     * Consulta las citas del profesional que ocupan la agenda
     * (`Cita::ocupaAgenda()`) y podrían quedar a menos de la separación
     * máxima del intervalo, con sus servicios y categorías precargados para
     * `incumpleSeparacionEntreCitas()`. `$excluirCitaId` omite esa cita.
     *
     * @return Builder<Cita>
     */
    private function citasCercanasDelProfesionalQuery(
        int $profesionalId,
        CarbonImmutable $inicio,
        CarbonImmutable $fin,
        ?int $excluirCitaId = null,
    ): Builder {
        return Cita::query()
            ->where('profesional_id', $profesionalId)
            ->ocupaAgenda()
            ->when($excluirCitaId !== null, fn (Builder $query) => $query->whereKeyNot($excluirCitaId))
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
     * Consulta las citas de la mascota que ocupan la agenda
     * (`Cita::ocupaAgenda()`) y se cruzan con el intervalo (R4: solo citas
     * contra citas). `$excluirCitaId` omite esa cita.
     *
     * @return Builder<Cita>
     */
    private function citasDeMascotaQuery(
        int $mascotaId,
        CarbonImmutable $inicio,
        CarbonImmutable $fin,
        ?int $excluirCitaId = null,
    ): Builder {
        return Cita::query()
            ->where('mascota_id', $mascotaId)
            ->ocupaAgenda()
            ->when($excluirCitaId !== null, fn (Builder $query) => $query->whereKeyNot($excluirCitaId))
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
