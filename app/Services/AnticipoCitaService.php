<?php

namespace App\Services;

use App\Models\AnticipoCita;
use App\Models\Cita;
use App\Models\PagoEnLinea;
use App\Models\Profesional;
use App\Models\Servicio;
use App\Models\User;
use App\Services\Pagos\AnticipoCitaPagoProcessor;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\Pagos\PagoEnLineaService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;

class AnticipoCitaService
{
    public function __construct(
        private PortalClienteService $portalCliente,
        private CitaService $citaService,
        private PagoEnLineaService $pagoEnLineaService,
        private AnticipoCitaPagoProcessor $procesador,
        private VentaService $ventaService,
        private AuditoriaService $auditoriaService,
    ) {}

    /**
     * Servicios activos que se pueden agendar desde el portal.
     *
     * @return Collection<int, Servicio>
     */
    public function serviciosAgendables(): Collection
    {
        return Servicio::query()
            ->where('activo', true)
            ->with('categoria:id,nombre')
            ->orderBy('nombre')
            ->get()
            ->reject(fn (Servicio $servicio): bool => $servicio->esQuirurgico())
            ->values();
    }

    /**
     * Profesionales activos que pueden aparecer en el formulario del portal.
     *
     * @return Collection<int, Profesional>
     */
    public function profesionalesActivos(): Collection
    {
        return Profesional::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido']);
    }

    /**
     * Consulta la disponibilidad después de comprobar mascota, ficha,
     * profesional y servicios en el ámbito de la cuenta autenticada.
     *
     * @param  list<int|string>  $servicioIds
     * @return array{fecha: string, duracion_minutos: int, intervalo_minutos: int, horarios: list<string>}
     */
    public function horariosDisponibles(
        User $cuenta,
        int $mascotaId,
        int $profesionalId,
        array $servicioIds,
        CarbonImmutable $fecha,
    ): array {
        $mascota = $this->portalCliente->mascota($cuenta, $mascotaId);
        $this->portalCliente->propietarioDeMascota($cuenta, $mascotaId);
        $profesional = Profesional::query()
            ->where('estado', 'activo')
            ->whereKey($profesionalId)
            ->firstOrFail();

        return $this->citaService->horariosDisponibles(
            $profesional,
            $this->buscarServiciosAgendables($servicioIds),
            $fecha,
            (int) $mascota->getKey(),
        );
    }

    /**
     * Retiene un horario y registra en la misma transacción el anticipo y el
     * pago local. La preferencia externa se crea después de liberar los locks.
     *
     * @param  list<int|string>  $servicioIds
     */
    public function agendar(
        User $cuenta,
        int $mascotaId,
        int $profesionalId,
        array $servicioIds,
        CarbonImmutable $inicio,
    ): Cita {
        if (! MercadoPagoClient::habilitado()) {
            abort(503, 'Pagos en línea no disponibles.');
        }

        if ($inicio->lte(now())) {
            throw ValidationException::withMessages([
                'inicio' => 'Selecciona un horario futuro disponible.',
            ]);
        }

        $minutosRetencion = (int) config('mercadopago.minutos_retencion', 30);

        if ($minutosRetencion < 1) {
            throw new LogicException('La retención de Mercado Pago debe ser de al menos un minuto.');
        }

        return DB::transaction(function () use ($cuenta, $mascotaId, $profesionalId, $servicioIds, $inicio, $minutosRetencion): Cita {
            $cuentaBloqueada = User::query()
                ->whereKey($cuenta->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $retencionActiva = Cita::query()
                ->where('estado', 'pendiente_pago')
                ->where('retenida_hasta', '>', now())
                ->whereHas('propietario', fn (Builder $query) => $query->where('user_id', $cuentaBloqueada->getKey()))
                ->exists();

            if ($retencionActiva) {
                throw ValidationException::withMessages([
                    'cita' => 'Ya tienes un horario retenido. Completa o cancela ese pago antes de agendar otra cita.',
                ]);
            }

            $mascota = $this->portalCliente->mascota($cuentaBloqueada, $mascotaId);
            $propietario = $this->portalCliente->propietarioDeMascota($cuentaBloqueada, $mascotaId);
            $profesional = Profesional::query()
                ->where('estado', 'activo')
                ->whereKey($profesionalId)
                ->firstOrFail();
            $servicios = $this->buscarServiciosAgendables($servicioIds, bloquear: true);
            $retenidaHasta = CarbonImmutable::now()->addMinutes($minutosRetencion);

            $cita = $this->citaService->schedule(
                $mascota,
                $propietario,
                $profesional,
                $servicios,
                $inicio,
                false,
                null,
                (int) $cuentaBloqueada->getKey(),
                null,
                'pendiente_pago',
                $retenidaHasta,
            );

            $totalCentavos = $cita->servicios->sum(
                fn (Servicio $servicio): int => Dinero::aCentavos((string) $servicio->pivot->precio),
            );
            $montoAnticipo = $this->calcularMontoAnticipo($totalCentavos);
            $anticipo = AnticipoCita::query()->create([
                'cita_id' => $cita->id,
                'monto' => Dinero::deCentavos($montoAnticipo),
                'estado' => 'pendiente',
            ]);

            $this->pagoEnLineaService->registrarPago($anticipo, $montoAnticipo);

            $this->auditoriaService->registrar(
                'cita_agendada_en_linea',
                'cita',
                $cita->id,
                null,
                [
                    'estado' => 'pendiente_pago',
                    'monto_anticipo' => Dinero::deCentavos($montoAnticipo),
                    'retenida_hasta' => $retenidaHasta->toDateTimeString(),
                ],
                (int) $cuentaBloqueada->getKey(),
                null,
                null,
            );

            return $cita;
        }, attempts: 3);
    }

    /**
     * Crea o recupera la preferencia Checkout Pro de una cita propia.
     */
    public function crearPreferencia(User $cuenta, int $citaId): PagoEnLinea
    {
        $cita = $this->portalCliente->cita($cuenta, $citaId);
        $anticipo = AnticipoCita::query()
            ->where('cita_id', $cita->id)
            ->with('pagoEnLinea')
            ->firstOrFail();

        if (
            $anticipo->estado !== 'pendiente'
            || $cita->estado !== 'pendiente_pago'
            || $cita->retenida_hasta === null
            || $cita->retenida_hasta->lte(now())
        ) {
            $this->citaService->liberarRetencionesVencidas();

            throw ValidationException::withMessages([
                'cita' => 'La retención de este horario venció. Elige otro horario para continuar.',
            ]);
        }

        $pago = $anticipo->pagoEnLinea;

        if ($pago === null) {
            throw new LogicException('El anticipo no tiene un pago en línea asociado.');
        }

        $urlRetorno = route('cliente.pagos.retorno', [
            'external_reference' => $pago->external_reference,
        ]);

        return $this->pagoEnLineaService->crearPreferencia($pago, [
            'items' => [[
                'id' => 'anticipo-cita-'.$cita->id,
                'title' => 'Anticipo para cita '.$cita->folio,
                'quantity' => 1,
                'unit_price' => (float) $anticipo->monto,
                'currency_id' => 'MXN',
            ]],
            'back_urls' => [
                'success' => $urlRetorno,
                'pending' => $urlRetorno,
                'failure' => $urlRetorno,
            ],
            'notification_url' => route('webhooks.mercado-pago'),
            'auto_return' => 'approved',
            'expires' => true,
            'expiration_date_to' => $cita->retenida_hasta->toIso8601String(),
            'payment_methods' => [
                'excluded_payment_types' => [
                    ['id' => 'ticket'],
                    ['id' => 'atm'],
                ],
            ],
        ]);
    }

    /**
     * Devuelve el anticipo asociado a una cita propia, si existe.
     */
    public function anticipoDeCliente(User $cuenta, int $citaId): ?AnticipoCita
    {
        $cita = $this->portalCliente->cita($cuenta, $citaId);

        return AnticipoCita::query()
            ->where('cita_id', $cita->id)
            ->with('pagoEnLinea')
            ->first();
    }

    /**
     * Busca un pago de cita a partir de la referencia del retorno, solo dentro
     * de las fichas y mascotas vinculadas a la cuenta autenticada.
     */
    public function pagoPorReferencia(User $cuenta, string $referencia): PagoEnLinea
    {
        $propietarioIds = $this->portalCliente->fichas($cuenta)->modelKeys();

        return PagoEnLinea::query()
            ->where('external_reference', $referencia)
            ->where('pagable_type', (new AnticipoCita)->getMorphClass())
            ->whereHasMorph('pagable', [AnticipoCita::class], fn (Builder $query) => $query
                ->whereHas('cita', fn (Builder $query) => $query
                    ->whereIn('propietario_id', $propietarioIds)))
            ->with('pagable.cita')
            ->firstOrFail();
    }

    /**
     * Cancela una cita propia y aplica el plazo de reembolso o retención.
     */
    public function cancelarPorCliente(
        User $cuenta,
        int $citaId,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cita {
        $this->portalCliente->cita($cuenta, $citaId);

        $anticipoParaReembolso = DB::transaction(function () use ($cuenta, $citaId, $ip, $userAgent): ?int {
            $cita = Cita::query()->whereKey($citaId)->lockForUpdate()->firstOrFail();
            $this->portalCliente->cita($cuenta, $citaId);

            if ($cita->inicio->lte(now())) {
                throw ValidationException::withMessages([
                    'cita' => 'Solo puedes cancelar una cita antes de su hora de inicio.',
                ]);
            }

            $anticipo = AnticipoCita::query()
                ->where('cita_id', $citaId)
                ->lockForUpdate()
                ->first();

            if ($anticipo === null) {
                $this->citaService->cancel($cita, (int) $cuenta->getKey(), $ip, $userAgent);

                return null;
            }

            if (
                $cita->estado === 'cancelada'
                && $anticipo->estado === 'pagado'
                && $anticipo->reembolso_idempotency_key !== null
            ) {
                return (int) $anticipo->getKey();
            }

            if ($anticipo->estado === 'aplicado') {
                throw ValidationException::withMessages([
                    'cita' => 'El anticipo ya se aplicó a una venta. Comunícate con la clínica para resolver el cobro.',
                ]);
            }

            if (! in_array($cita->estado, ['pendiente', 'confirmada', 'pendiente_pago'], true)) {
                throw ValidationException::withMessages([
                    'cita' => 'Esta cita ya no se puede cancelar.',
                ]);
            }

            $estadoAnterior = $cita->estado;
            $cita->update([
                'estado' => 'cancelada',
                'retenida_hasta' => null,
            ]);
            $this->auditoriaService->registrar(
                'cita_cancelada',
                'cita',
                $cita->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'cancelada'],
                (int) $cuenta->getKey(),
                $ip,
                $userAgent,
            );

            if ($anticipo->estado !== 'pagado') {
                return null;
            }

            $horasReembolso = $this->horasReembolso();

            if ($cita->inicio->gte(now()->addHours($horasReembolso))) {
                $anticipo->update([
                    'reembolso_idempotency_key' => $anticipo->reembolso_idempotency_key ?? (string) Str::uuid(),
                    'reembolso_solicitado_at' => $anticipo->reembolso_solicitado_at ?? now(),
                ]);

                return (int) $anticipo->getKey();
            }

            $pago = $anticipo->pagoEnLinea()->firstOrFail();

            if ($pago->mp_payment_id === null) {
                throw new LogicException('No se puede retener un anticipo que no tiene pago aprobado.');
            }

            $anticipo->update(['estado' => 'retenido']);
            $this->ventaService->registrarCargoAnticipo($anticipo, $pago->mp_payment_id);
            $this->auditoriaService->registrar(
                'anticipo_retenido',
                'anticipo_cita',
                $anticipo->id,
                ['estado' => 'pagado'],
                ['estado' => 'retenido', 'monto' => $anticipo->monto],
                (int) $cuenta->getKey(),
                $ip,
                $userAgent,
            );

            return null;
        }, attempts: 3);

        if ($anticipoParaReembolso !== null) {
            $this->procesador->solicitarReembolso($anticipoParaReembolso);
        }

        return Cita::query()->findOrFail($citaId);
    }

    /**
     * Cancela una cita desde la clínica; cualquier anticipo pagado se reembolsa.
     */
    public function cancelarPorClinica(
        Cita $cita,
        ?int $userId = null,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cita {
        $anticipoParaReembolso = DB::transaction(function () use ($cita, $userId, $ip, $userAgent): ?int {
            $citaBloqueada = Cita::query()->whereKey($cita->getKey())->lockForUpdate()->firstOrFail();
            $anticipo = AnticipoCita::query()
                ->where('cita_id', $citaBloqueada->id)
                ->lockForUpdate()
                ->first();

            if ($anticipo === null) {
                $this->citaService->cancel($citaBloqueada, $userId, $ip, $userAgent);

                return null;
            }

            if ($anticipo->estado === 'aplicado') {
                throw ValidationException::withMessages([
                    'cita' => 'El anticipo ya se aplicó a una venta. Registra primero la devolución correspondiente.',
                ]);
            }

            if (! in_array($citaBloqueada->estado, ['pendiente', 'confirmada', 'pendiente_pago'], true)) {
                throw ValidationException::withMessages([
                    'cita' => 'Esta cita ya no se puede cancelar.',
                ]);
            }

            $estadoAnterior = $citaBloqueada->estado;
            $citaBloqueada->update([
                'estado' => 'cancelada',
                'retenida_hasta' => null,
            ]);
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

            if ($anticipo->estado === 'pagado') {
                $anticipo->update([
                    'reembolso_idempotency_key' => $anticipo->reembolso_idempotency_key ?? (string) Str::uuid(),
                    'reembolso_solicitado_at' => $anticipo->reembolso_solicitado_at ?? now(),
                ]);

                return (int) $anticipo->getKey();
            }

            return null;
        }, attempts: 3);

        if ($anticipoParaReembolso !== null) {
            $this->procesador->solicitarReembolso($anticipoParaReembolso);
        }

        return $cita->refresh();
    }

    /**
     * Marca la inasistencia y retiene cualquier anticipo ya pagado.
     */
    public function marcarNoAsistio(
        Cita $cita,
        int $userId,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Cita {
        return DB::transaction(function () use ($cita, $userId, $ip, $userAgent): Cita {
            $citaBloqueada = Cita::query()->whereKey($cita->getKey())->lockForUpdate()->firstOrFail();
            $citaMarcada = $this->citaService->markNoShow($citaBloqueada, $userId, $ip, $userAgent);
            $anticipo = AnticipoCita::query()
                ->where('cita_id', $citaMarcada->id)
                ->lockForUpdate()
                ->first();

            if ($anticipo?->estado !== 'pagado') {
                return $citaMarcada;
            }

            $pago = $anticipo->pagoEnLinea()->firstOrFail();

            if ($pago->mp_payment_id === null) {
                throw new LogicException('No se puede retener un anticipo que no tiene pago aprobado.');
            }

            $anticipo->update(['estado' => 'retenido']);
            $this->ventaService->registrarCargoAnticipo($anticipo, $pago->mp_payment_id);
            $this->auditoriaService->registrar(
                'anticipo_retenido',
                'anticipo_cita',
                $anticipo->id,
                ['estado' => 'pagado'],
                ['estado' => 'retenido', 'monto' => $anticipo->monto],
                $userId,
                $ip,
                $userAgent,
            );

            return $citaMarcada;
        }, attempts: 3);
    }

    /**
     * @param  list<int|string>  $servicioIds
     * @return Collection<int, Servicio>
     */
    private function buscarServiciosAgendables(array $servicioIds, bool $bloquear = false): Collection
    {
        $ids = array_values(array_unique(array_map('intval', $servicioIds)));

        if ($ids === [] || count($ids) !== count($servicioIds) || min($ids) < 1) {
            throw ValidationException::withMessages([
                'servicios' => 'Selecciona servicios válidos para la cita.',
            ]);
        }

        $servicios = Servicio::query()
            ->where('activo', true)
            ->whereKey($ids)
            ->with('categoria:id,nombre')
            ->when($bloquear, fn (Builder $query) => $query->lockForUpdate())
            ->get();

        if ($servicios->count() !== count($ids) || $servicios->contains(
            fn (Servicio $servicio): bool => $servicio->esQuirurgico(),
        )) {
            throw ValidationException::withMessages([
                'servicios' => 'Uno o más servicios ya no están disponibles para agendar en línea.',
            ]);
        }

        return $servicios;
    }

    private function calcularMontoAnticipo(int $totalCentavos): int
    {
        $porcentaje = (int) config('clinica.anticipo.porcentaje', 30);
        $minimoCentavos = Dinero::aCentavos((string) config('clinica.anticipo.minimo', '100.00'));

        if ($porcentaje < 1 || $porcentaje > 100 || $minimoCentavos < 0) {
            throw new LogicException('La configuración del anticipo de citas no es válida.');
        }

        if ($totalCentavos <= 0) {
            throw ValidationException::withMessages([
                'servicios' => 'El total de los servicios debe ser mayor que cero.',
            ]);
        }

        $porcentajeCentavos = intdiv($totalCentavos * $porcentaje + 50, 100);

        return min($totalCentavos, max($minimoCentavos, $porcentajeCentavos));
    }

    private function horasReembolso(): int
    {
        $horas = (int) config('clinica.anticipo.horas_reembolso', 24);

        if ($horas < 0) {
            throw new LogicException('La ventana de reembolso del anticipo no puede ser negativa.');
        }

        return $horas;
    }
}
