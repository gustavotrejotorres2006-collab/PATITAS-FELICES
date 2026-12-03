<?php

namespace App\Services;

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\CirugiaInsumo;
use App\Models\Cita;
use App\Models\EspacioClinico;
use App\Models\Hospitalizacion;
use App\Models\MonitoreoHospitalario;
use App\Models\Profesional;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class HospitalizacionService
{
    /**
     * Minutos de separación obligatoria antes y después de cada cirugía
     * (preparación, recuperación y desinfección).
     */
    private const SEPARACION_QUIRURGICA_MINUTOS = 90;

    /**
     * Duración máxima permitida para una cirugía; coincide con la validación
     * `duracion_minutos` del controlador y delimita la ventana de búsqueda.
     */
    private const DURACION_MAXIMA_CIRUGIA_MINUTOS = 720;

    public function __construct(
        private InventarioService $inventarioService,
        private DisponibilidadAgendaService $disponibilidadAgendaService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function createSpace(array $data, User $user): EspacioClinico
    {
        return EspacioClinico::query()->create([
            'nombre' => $data['nombre'],
            'tipo' => $data['tipo'],
            'estado' => 'disponible',
            'activo' => true,
            'creado_por' => $user->id,
        ]);
    }

    /**
     * Programa una cirugía de una atención abierta con nota clínica y
     * propietario, tras verificar la disponibilidad del quirófano y de ambos
     * profesionales (`ensureSurgerySlotAvailable()`).
     *
     * El estado actual del quirófano (disponible, ocupado o en limpieza) no
     * impide reservarlo a futuro: solo se exige que sea un quirófano activo y
     * que el horario no se solape con otra cirugía programada.
     *
     * Regla «bloquear antes de leer»: bloquea en orden atención → quirófano
     * → profesionales (por id) antes de cualquier lectura sin bloqueo; las
     * comprobaciones previas a los candados solo usan columnas de la atención
     * ya bloqueada, y la de la nota clínica se hace tras ellos. Con
     * REPEATABLE READ, InnoDB fija la instantánea en la primera lectura sin
     * bloqueo; si esta ocurriera antes de esperar un candado, la validación
     * de disponibilidad no vería la cirugía que confirmó quien lo tenía (la
     * conexión usa además READ COMMITTED, `config/database.php`).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function scheduleSurgery(array $data, User $user): Cirugia
    {
        return DB::transaction(function () use ($data, $user): Cirugia {
            $attention = Atencion::query()
                ->whereKey($data['atencion_id'])
                ->lockForUpdate()
                ->firstOrFail();

            if ($attention->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'atencion_id' => 'La atención está cerrada y no admite nuevos procedimientos.',
                ]);
            }

            if (! $attention->propietario_id) {
                throw ValidationException::withMessages([
                    'atencion_id' => 'La atención debe tener un propietario asociado para registrar su consentimiento.',
                ]);
            }

            if (
                isset($data['propietario_id'])
                && (int) $data['propietario_id'] !== (int) $attention->propietario_id
            ) {
                throw ValidationException::withMessages([
                    'propietario_id' => 'El consentimiento debe corresponder al propietario de la atención.',
                ]);
            }

            $space = $this->lockOperatingRoom((int) $data['espacio_id']);
            $professionals = $this->lockSurgeryProfessionals($data);

            if ($attention->notas()->doesntExist()) {
                throw ValidationException::withMessages([
                    'atencion_id' => 'Registra una nota clínica antes de programar la cirugía.',
                ]);
            }

            $start = CarbonImmutable::parse($data['programada_at']);
            $duration = (int) $data['duracion_minutos'];
            $end = $start->addMinutes($duration);

            $this->ensureSurgerySlotAvailable($space, $professionals, $start, $end, null);

            return Cirugia::query()->create([
                'folio' => 'CIR-'.Str::upper((string) Str::ulid()),
                'atencion_id' => $attention->id,
                'espacio_id' => $space->id,
                'cirujano_id' => (int) $data['cirujano_id'],
                'anestesiologo_id' => (int) $data['anestesiologo_id'],
                'propietario_id' => $attention->propietario_id,
                'programada_at' => $start,
                'duracion_minutos' => $duration,
                'estado' => 'programada',
                'consentimiento_firmado_at' => now(),
                'consentimiento_verificado_por' => $user->id,
                'observaciones' => $data['observaciones'] ?? null,
            ]);
        }, attempts: 3);
    }

    /**
     * Cancela una cirugía programada y registra `cirugia_cancelada`.
     *
     * Se permite aunque la hora programada ya haya pasado (cirugía vencida
     * que no se realizó). Al dejar de estar `programada`, la cirugía deja de
     * ocupar el quirófano y la agenda de ambos profesionales, y ya no impide
     * cerrar la atención. No modifica el estado del quirófano, el inventario
     * ni la atención.
     *
     * Bloquea en orden atención → cirugía (como `rescheduleSurgery()`) y,
     * sobre esas filas bloqueadas, vuelve a exigir que `$user` sea
     * Administrador o participe en la cirugía (`Cirugia::involucraA()`); si
     * ya no participa (por ejemplo, se reasignó entretanto), lanza
     * ModelNotFoundException (404), como `ClinicaService::closeAttention()`.
     *
     * La auditoría guarda `motivo_registrado` y no el texto del motivo, que
     * queda en `cirugias.motivo_cancelacion`.
     *
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    public function cancelSurgery(
        Cirugia $surgery,
        string $reason,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cirugia {
        $actor = $this->surgeryActor($user);

        return DB::transaction(function () use ($surgery, $reason, $user, $actor, $ip, $userAgent): Cirugia {
            $attention = Atencion::query()
                ->whereKey($surgery->atencion_id)
                ->lockForUpdate()
                ->firstOrFail();
            $surgery = Cirugia::query()->whereKey($surgery->id)->lockForUpdate()->firstOrFail();
            $surgery->setRelation('atencion', $attention);

            $this->ensureSurgeryParticipant($surgery, $actor);

            if ($surgery->estado !== 'programada') {
                throw ValidationException::withMessages([
                    'cirugia' => 'Solo se pueden cancelar cirugías programadas.',
                ]);
            }

            $surgery->update([
                'estado' => 'cancelada',
                'cancelada_at' => now(),
                'cancelada_por' => $user->id,
                'motivo_cancelacion' => $reason,
            ]);

            $this->auditoriaService->registrar(
                'cirugia_cancelada',
                'cirugia',
                $surgery->id,
                [
                    'estado' => 'programada',
                    'programada_at' => $surgery->programada_at->toDateTimeString(),
                ],
                [
                    'estado' => 'cancelada',
                    'motivo_registrado' => trim($reason) !== '',
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $surgery;
        }, attempts: 3);
    }

    /**
     * Reprograma una cirugía programada: cambia quirófano, profesionales,
     * horario y duración, y registra `cirugia_reprogramada` con los valores
     * anteriores y nuevos.
     *
     * Bloquea en el orden atención → cirugía → quirófano → profesionales (por
     * id), coherente con `scheduleSurgery()`, y vuelve a comprobar el estado
     * bajo bloqueo para rechazar una instancia obsoleta (por ejemplo, una
     * cirugía completada o cancelada entretanto). Revalida la disponibilidad
     * excluyendo la propia cirugía y exige reconfirmar el consentimiento, que
     * queda registrado con la fecha actual y el usuario que lo verificó.
     *
     * Sobre la atención y la cirugía bloqueadas vuelve a exigir que `$user`
     * sea Administrador o participe en la cirugía (`Cirugia::involucraA()`);
     * si ya no participa lanza ModelNotFoundException (404), como
     * `ClinicaService::closeAttention()`.
     *
     * Regla «bloquear antes de leer»: todos los candados se toman antes de
     * cualquier lectura sin bloqueo (las comprobaciones intermedias solo usan
     * columnas de las filas ya bloqueadas), de modo que la validación de
     * disponibilidad ve lo confirmado por quien tenía el candado aunque la
     * conexión usara REPEATABLE READ (usa READ COMMITTED,
     * `config/database.php`).
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     * @throws ModelNotFoundException
     */
    public function rescheduleSurgery(
        Cirugia $surgery,
        array $data,
        User $user,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cirugia {
        $actor = $this->surgeryActor($user);

        return DB::transaction(function () use ($surgery, $data, $user, $actor, $ip, $userAgent): Cirugia {
            $attention = Atencion::query()
                ->whereKey($surgery->atencion_id)
                ->lockForUpdate()
                ->firstOrFail();
            $surgery = Cirugia::query()->whereKey($surgery->id)->lockForUpdate()->firstOrFail();
            $surgery->setRelation('atencion', $attention);

            $this->ensureSurgeryParticipant($surgery, $actor);

            if ($surgery->estado !== 'programada') {
                throw ValidationException::withMessages([
                    'cirugia' => 'Solo se pueden reprogramar cirugías programadas.',
                ]);
            }

            if ($attention->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'cirugia' => 'La atención está cerrada y no admite cambios en sus procedimientos.',
                ]);
            }

            if (empty($data['consentimiento_firmado'])) {
                throw ValidationException::withMessages([
                    'consentimiento_firmado' => 'Confirma que el propietario firmó el consentimiento antes de reprogramar la cirugía.',
                ]);
            }

            $space = $this->lockOperatingRoom((int) $data['espacio_id']);
            $professionals = $this->lockSurgeryProfessionals($data);

            $start = CarbonImmutable::parse($data['programada_at']);
            $duration = (int) $data['duracion_minutos'];
            $end = $start->addMinutes($duration);

            if ($start->lt(CarbonImmutable::now()->startOfMinute())) {
                throw ValidationException::withMessages([
                    'programada_at' => 'La fecha de cirugía debe ser actual o futura.',
                ]);
            }

            $this->ensureSurgerySlotAvailable($space, $professionals, $start, $end, $surgery->id);

            $previous = $this->schedulingSnapshot($surgery);

            $surgery->update([
                'espacio_id' => $space->id,
                'cirujano_id' => (int) $data['cirujano_id'],
                'anestesiologo_id' => (int) $data['anestesiologo_id'],
                'programada_at' => $start,
                'duracion_minutos' => $duration,
                'consentimiento_firmado_at' => now(),
                'consentimiento_verificado_por' => $user->id,
            ]);

            $this->auditoriaService->registrar(
                'cirugia_reprogramada',
                'cirugia',
                $surgery->id,
                $previous,
                $this->schedulingSnapshot($surgery),
                $user->id,
                $ip,
                $userAgent,
            );

            return $surgery;
        }, attempts: 3);
    }

    /**
     * Completa la cirugía y descuenta sus insumos.
     *
     * Orden de bloqueo: cirugía → quirófano → todos los productos de los
     * insumos en una sola consulta y en orden ascendente de `id`
     * (`InventarioService::bloquearProductos()`) → lotes (dentro de
     * `consume()`), el mismo orden de productos que ventas y vacunas, para
     * evitar interbloqueos entre flujos que consumen varios productos.
     *
     * @param  array<int, array<string, mixed>>  $supplies
     */
    public function completeSurgery(Cirugia $surgery, array $supplies, User $user): Cirugia
    {
        return DB::transaction(function () use ($surgery, $supplies, $user): Cirugia {
            $surgery = Cirugia::query()->whereKey($surgery->id)->lockForUpdate()->firstOrFail();

            if ($surgery->estado !== 'programada') {
                throw ValidationException::withMessages([
                    'cirugia' => 'Solo se pueden completar cirugías programadas.',
                ]);
            }

            if (now()->lt($surgery->programada_at)) {
                throw ValidationException::withMessages([
                    'cirugia' => 'La cirugía no puede marcarse como terminada antes de la hora programada.',
                ]);
            }

            $space = EspacioClinico::query()
                ->whereKey($surgery->espacio_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($space->estado !== 'disponible') {
                throw ValidationException::withMessages([
                    'espacio' => 'El quirófano debe estar disponible y desinfectado para cerrar la cirugía.',
                ]);
            }

            $products = $this->inventarioService->bloquearProductos(array_column($supplies, 'producto_id'));

            foreach ($supplies as $index => $supply) {
                $product = $products->get((int) $supply['producto_id']);

                if (! $product || $product->estado !== 'activo') {
                    throw ValidationException::withMessages([
                        "insumos.{$index}.producto_id" => 'Selecciona un producto activo.',
                    ]);
                }

                $movements = $this->inventarioService->consume(
                    $product,
                    (float) $supply['cantidad'],
                    $user,
                    'Insumo utilizado en la cirugía '.$surgery->folio,
                    Cirugia::class,
                    $surgery->id,
                );

                foreach ($movements as $movement) {
                    CirugiaInsumo::query()->create([
                        'cirugia_id' => $surgery->id,
                        'producto_id' => $movement->producto_id,
                        'lote_id' => $movement->lote_id,
                        'movimiento_id' => $movement->id,
                        'numero_lote' => $movement->lote?->numero_lote,
                        'cantidad' => $movement->cantidad,
                        'costo_unitario' => $movement->costo_unitario,
                    ]);
                }
            }

            $surgery->update([
                'estado' => 'completada',
                'completada_at' => now(),
                'completada_por' => $user->id,
            ]);
            $space->update(['estado' => 'limpieza']);

            return $surgery->fresh(['espacio', 'insumos']);
        }, attempts: 3);
    }

    /**
     * Ingresa la atención a un espacio de hospitalización disponible.
     *
     * Las lecturas sin bloqueo (notas e internaciones de la atención) se
     * hacen tras bloquear la atención, que serializa los ingresos de la misma
     * atención; el espacio se bloquea después con una lectura con bloqueo,
     * que siempre ve la versión confirmada más reciente, y nada se lee sin
     * bloqueo tras él, de modo que la regla «bloquear antes de leer» se
     * cumple también con REPEATABLE READ.
     */
    public function admit(Atencion $attention, EspacioClinico $space, User $user): Hospitalizacion
    {
        return DB::transaction(function () use ($attention, $space, $user): Hospitalizacion {
            $attention = Atencion::query()->whereKey($attention->id)->lockForUpdate()->firstOrFail();

            if ($attention->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'atencion_id' => 'La atención está cerrada y no admite nuevos procedimientos.',
                ]);
            }

            if (! $attention->hospitalizacion_recomendada) {
                throw ValidationException::withMessages([
                    'atencion_id' => 'La atención debe recomendar hospitalización antes del ingreso.',
                ]);
            }

            if ($attention->notas()->doesntExist()) {
                throw ValidationException::withMessages([
                    'atencion_id' => 'Registra una nota clínica antes del ingreso hospitalario.',
                ]);
            }

            if ($attention->hospitalizaciones()->where('estado', 'internada')->exists()) {
                throw ValidationException::withMessages([
                    'atencion_id' => 'La atención ya tiene una hospitalización activa.',
                ]);
            }

            $lockedSpace = EspacioClinico::query()
                ->whereKey($space->id)
                ->where('tipo', 'hospitalizacion')
                ->where('estado', 'disponible')
                ->where('activo', true)
                ->lockForUpdate()
                ->firstOrFail();

            $hospitalization = Hospitalizacion::query()->create([
                'folio' => 'HOS-'.Str::upper((string) Str::ulid()),
                'atencion_id' => $attention->id,
                'espacio_id' => $lockedSpace->id,
                'ingresada_at' => now(),
                'ingresada_por' => $user->id,
                'estado' => 'internada',
            ]);

            $lockedSpace->update(['estado' => 'ocupado']);

            return $hospitalization;
        }, attempts: 3);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function recordMonitoring(
        Hospitalizacion $hospitalization,
        array $data,
        User $user,
    ): MonitoreoHospitalario {
        return DB::transaction(function () use ($hospitalization, $data, $user): MonitoreoHospitalario {
            $hospitalization = Hospitalizacion::query()
                ->whereKey($hospitalization->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($hospitalization->estado !== 'internada') {
                throw ValidationException::withMessages([
                    'hospitalizacion' => 'Solo se puede monitorear una hospitalización activa.',
                ]);
            }

            $attention = Atencion::query()
                ->whereKey($hospitalization->atencion_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($attention->estado !== 'abierta') {
                throw ValidationException::withMessages([
                    'hospitalizacion' => 'La atención está cerrada y no admite nuevas notas de monitoreo.',
                ]);
            }

            $lastMonitoring = $hospitalization->monitoreos()
                ->orderByDesc('registrada_at')
                ->orderByDesc('id')
                ->first();
            $nextMonitoringAt = ($lastMonitoring?->registrada_at ?? $hospitalization->ingresada_at)
                ->copy()
                ->addHours(4);

            if (now()->lt($nextMonitoringAt)) {
                throw ValidationException::withMessages([
                    'monitoreo' => 'El siguiente monitoreo estará disponible a partir de '.$nextMonitoringAt->format('d/m/Y H:i').'.',
                ]);
            }

            $monitoring = $hospitalization->monitoreos()->create([
                'registrada_por' => $user->id,
                'registrada_at' => now(),
                'temperatura_c' => $data['temperatura_c'] ?? null,
                'frecuencia_cardiaca' => $data['frecuencia_cardiaca'] ?? null,
                'frecuencia_respiratoria' => $data['frecuencia_respiratoria'] ?? null,
                'tratamiento' => $data['tratamiento'],
                'nota_progreso' => $data['nota_progreso'],
            ]);

            $previousNote = $attention->notas()->orderByDesc('version')->firstOrFail();
            $attention->notas()->create([
                'profesional_id' => $attention->profesional_id,
                'autor_id' => $user->id,
                'contenido' => $data['nota_progreso'],
                'version' => $previousNote->version + 1,
                'nota_anterior_id' => $previousNote->id,
            ]);

            return $monitoring;
        }, attempts: 3);
    }

    public function discharge(Hospitalizacion $hospitalization, User $user): Hospitalizacion
    {
        return DB::transaction(function () use ($hospitalization, $user): Hospitalizacion {
            $hospitalization = Hospitalizacion::query()
                ->whereKey($hospitalization->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($hospitalization->estado !== 'internada') {
                throw ValidationException::withMessages([
                    'hospitalizacion' => 'La hospitalización ya fue dada de alta.',
                ]);
            }

            if (! $hospitalization->monitoreos()->whereNotNull('nota_progreso')->where('nota_progreso', '!=', '')->exists()) {
                throw ValidationException::withMessages([
                    'nota_progreso' => 'Registra al menos una nota de progreso antes de dar el alta.',
                ]);
            }

            $space = EspacioClinico::query()
                ->whereKey($hospitalization->espacio_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($space->estado !== 'ocupado') {
                throw ValidationException::withMessages([
                    'espacio' => 'La cama debe permanecer ocupada hasta registrar el alta.',
                ]);
            }

            $hospitalization->update([
                'estado' => 'alta',
                'alta_at' => now(),
                'dada_por' => $user->id,
            ]);
            $space->update(['estado' => 'limpieza']);

            return $hospitalization->fresh();
        }, attempts: 3);
    }

    public function disinfect(EspacioClinico $space, User $user): EspacioClinico
    {
        return DB::transaction(function () use ($space, $user): EspacioClinico {
            $space = EspacioClinico::query()->whereKey($space->id)->lockForUpdate()->firstOrFail();

            if ($space->estado !== 'limpieza') {
                throw ValidationException::withMessages([
                    'espacio' => 'Solo se puede desinfectar un espacio que esté pendiente de limpieza.',
                ]);
            }

            $space->update([
                'estado' => 'disponible',
                'desinfectado_at' => now(),
                'desinfectado_por' => $user->id,
            ]);

            return $space->refresh();
        }, attempts: 3);
    }

    /**
     * Actor de una operación sobre una cirugía: si `$user` es Administrador
     * (accede a todas) y, si no, su perfil profesional (o `null` si no lo
     * tiene). Se resuelve antes de abrir la transacción para que sus lecturas
     * no precedan a los candados.
     *
     * @return array{administrador: bool, profesional: ?Profesional}
     */
    private function surgeryActor(User $user): array
    {
        if ($user->esAdministrador()) {
            return ['administrador' => true, 'profesional' => null];
        }

        $professional = $user->profesional;

        return [
            'administrador' => false,
            'profesional' => $professional instanceof Profesional ? $professional : null,
        ];
    }

    /**
     * Exige, sobre la cirugía bloqueada (con su atención bloqueada como
     * relación `atencion`), que el actor sea Administrador o participe en
     * ella (`Cirugia::involucraA()`). Regla de acceso provisional: responsable
     * de la atención, cirujano, anestesiólogo o Administrador.
     *
     * @param  array{administrador: bool, profesional: ?Profesional}  $actor
     *
     * @throws ModelNotFoundException
     */
    private function ensureSurgeryParticipant(Cirugia $surgery, array $actor): void
    {
        if ($actor['administrador']) {
            return;
        }

        if ($actor['profesional'] === null || ! $surgery->involucraA($actor['profesional'])) {
            throw (new ModelNotFoundException)->setModel(Cirugia::class, [$surgery->id]);
        }
    }

    /**
     * Datos de programación de la cirugía que se registran en la auditoría
     * de una reprogramación.
     *
     * @return array{espacio_id: int, cirujano_id: int, anestesiologo_id: int, programada_at: string, duracion_minutos: int, consentimiento_firmado_at: string, consentimiento_verificado_por: int}
     */
    private function schedulingSnapshot(Cirugia $surgery): array
    {
        return [
            'espacio_id' => (int) $surgery->espacio_id,
            'cirujano_id' => (int) $surgery->cirujano_id,
            'anestesiologo_id' => (int) $surgery->anestesiologo_id,
            'programada_at' => $surgery->programada_at->toDateTimeString(),
            'duracion_minutos' => $surgery->duracion_minutos,
            'consentimiento_firmado_at' => $surgery->consentimiento_firmado_at->toDateTimeString(),
            'consentimiento_verificado_por' => (int) $surgery->consentimiento_verificado_por,
        ];
    }

    /**
     * Verifica que el quirófano y ambos profesionales estén libres en el
     * intervalo [inicio, fin), con el margen de separación quirúrgica:
     *
     * 1. Jornada, bloqueos y estado de los profesionales
     *    (`DisponibilidadAgendaService::ensureAvailable()`).
     * 2. Ninguna otra cirugía programada del quirófano, del cirujano o del
     *    anestesiólogo a menos de `SEPARACION_QUIRURGICA_MINUTOS`.
     * 3. Ninguna cita que ocupe la agenda (`Cita::ocupaAgenda()`) de alguno
     *    de los profesionales dentro de ese margen.
     *
     * `$exceptSurgeryId` excluye a la propia cirugía al reprogramarla. Las
     * instancias recibidas deben estar bloqueadas por el llamador.
     *
     * @param  Collection<int, Profesional>  $professionals
     *
     * @throws ValidationException
     */
    private function ensureSurgerySlotAvailable(
        EspacioClinico $space,
        Collection $professionals,
        CarbonImmutable $start,
        CarbonImmutable $end,
        ?int $exceptSurgeryId,
    ): void {
        $professionalIds = $professionals->map(fn (Profesional $professional): int => (int) $professional->id)->all();

        $this->disponibilidadAgendaService->ensureAvailable($professionals, $start, $end, 'programada_at');

        // Intervalo bloqueado por la cirugía, incluido el margen de separación.
        $blockedStart = $start->subMinutes(self::SEPARACION_QUIRURGICA_MINUTOS);
        $blockedEnd = $end->addMinutes(self::SEPARACION_QUIRURGICA_MINUTOS);

        // La ventana de búsqueda solo preselecciona candidatas: una cirugía existente
        // puede iniciar hasta la duración máxima antes del intervalo bloqueado y aún traslaparse.
        $searchStart = $blockedStart->subMinutes(self::DURACION_MAXIMA_CIRUGIA_MINUTOS);

        $surgeries = Cirugia::query()
            ->where('estado', 'programada')
            ->when($exceptSurgeryId !== null, fn (Builder $query) => $query->whereKeyNot($exceptSurgeryId))
            ->whereBetween('programada_at', [$searchStart, $blockedEnd])
            ->where(function (Builder $query) use ($space, $professionalIds): void {
                $query->where('espacio_id', $space->id)
                    ->orWhereIn('cirujano_id', $professionalIds)
                    ->orWhereIn('anestesiologo_id', $professionalIds);
            })
            ->get();

        foreach ($surgeries as $existingSurgery) {
            $existingStart = CarbonImmutable::instance($existingSurgery->programada_at);
            $existingEnd = $existingStart->addMinutes($existingSurgery->duracion_minutos);

            if ($existingStart->lt($blockedEnd) && $existingEnd->gt($blockedStart)) {
                throw ValidationException::withMessages([
                    'programada_at' => 'El quirófano, el cirujano o el anestesiólogo ya tienen un procedimiento en ese horario.',
                ]);
            }
        }

        $appointmentConflict = Cita::query()
            ->ocupaAgenda()
            ->where('inicio', '<', $blockedEnd)
            ->where('fin', '>', $blockedStart)
            ->where(function (Builder $query) use ($professionalIds): void {
                $query->whereIn('profesional_id', $professionalIds)
                    ->orWhereHas('profesionales', fn (Builder $participants) => $participants
                        ->whereIn('profesionales.id', $professionalIds));
            })
            ->exists();

        if ($appointmentConflict) {
            throw ValidationException::withMessages([
                'programada_at' => 'El cirujano o el anestesiólogo tienen una cita que se cruza con el horario de cirugía.',
            ]);
        }
    }

    /**
     * Bloquea el quirófano activo indicado. Su estado actual no se exige: la
     * ocupación futura se controla por solape de horarios.
     */
    private function lockOperatingRoom(int $spaceId): EspacioClinico
    {
        return EspacioClinico::query()
            ->whereKey($spaceId)
            ->where('tipo', 'quirofano')
            ->where('activo', true)
            ->lockForUpdate()
            ->firstOrFail();
    }

    /**
     * Valida que cirujano y anestesiólogo sean profesionales distintos y
     * activos, y los bloquea en orden de id.
     *
     * @param  array<string, mixed>  $data
     * @return EloquentCollection<int, Profesional>
     *
     * @throws ValidationException
     */
    private function lockSurgeryProfessionals(array $data): EloquentCollection
    {
        $professionalIds = [(int) $data['cirujano_id'], (int) $data['anestesiologo_id']];

        if ($professionalIds[0] === $professionalIds[1]) {
            throw ValidationException::withMessages([
                'anestesiologo_id' => 'El cirujano y el anestesiólogo deben ser profesionales distintos.',
            ]);
        }

        $professionals = Profesional::query()
            ->whereKey($professionalIds)
            ->where('estado', 'activo')
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($professionals->count() !== 2) {
            throw ValidationException::withMessages([
                'cirujano_id' => 'Selecciona profesionales activos para el procedimiento.',
            ]);
        }

        return $professionals;
    }
}
