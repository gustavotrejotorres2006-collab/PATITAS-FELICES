<?php

namespace App\Services;

use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\Reembolso;
use App\Models\SolicitudDevolucionPedido;
use App\Models\User;
use App\Models\Venta;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Devoluciones de pedidos en línea ya entregados.
 *
 * Aplica las reglas de `DevolucionService` (plazo, cantidades, importes
 * prorrateados y destino de la mercancía), pero reembolsa por Mercado Pago y
 * no usa la caja. Para no reembolsar dos veces ni dejar registros a medias:
 *
 * 1. La solicitud se guarda `pendiente` antes de llamar a la API y bloquea
 *    otra devolución del mismo pedido.
 * 2. Antes de cada envío se consulta lo ya reembolsado; solo se envía si
 *    consta que falta, siempre con el importe exacto y la misma clave.
 * 3. La devolución y el inventario se registran cuando se confirma el
 *    reembolso (`PedidoPagoProcessor::acreditarSolicitud()`).
 * 4. Ante la duda (corte de red, error del servidor) queda `pendiente`: se
 *    comprueba de nuevo, la concluye el aviso de Mercado Pago o la resuelve
 *    un Administrador después de revisar el panel de Mercado Pago.
 */
class DevolucionPedidoService
{
    public const MENSAJE_PENDIENTE = 'Este pedido tiene una devolución por confirmar en Mercado Pago. Compruébala antes de registrar otra.';

    private const CONFIRMADO = 'confirmado';

    private const NO_REALIZADO = 'no_realizado';

    private const EXTERNO = 'externo';

    private const INDETERMINADO = 'indeterminado';

    /**
     * Segundos que dura el bloqueo de una solicitud: supera la suma de los
     * tiempos de espera de las consultas y del envío.
     */
    private const SEGUNDOS_BLOQUEO = 150;

    public function __construct(
        private DevolucionService $devolucionService,
        private PagoEnLineaService $pagoEnLineaService,
        private PedidoPagoProcessor $pedidoPagoProcessor,
        private AuditoriaService $auditoriaService,
    ) {}

    /**
     * Motivo por el que el pedido no admite una devolución, o NULL si la admite.
     */
    public function impedimento(Pedido $pedido, ?Venta $venta, ?PagoEnLinea $pago): ?string
    {
        return match (true) {
            $pedido->estado === Pedido::ESTADO_REEMBOLSADO => 'Este pedido ya se reembolsó por completo.',
            $pedido->estado !== Pedido::ESTADO_ENTREGADO || $venta === null => 'Solo se devuelven pedidos ya entregados.',
            $pago === null || $pago->estado_mp !== 'approved' || $pago->mp_payment_id === null => 'El pago de este pedido no está aprobado en Mercado Pago (puede estar reembolsado o en contracargo). Revisa el panel de Mercado Pago.',
            $venta->estado === VentaService::ESTADO_DEVUELTA => 'Este pedido ya se devolvió por completo.',
            CarbonImmutable::now()->greaterThan($this->devolucionService->fechaLimite($venta)) => 'El plazo de '.$this->devolucionService->plazoDias().' días para devolver este pedido venció el '.$this->devolucionService->fechaLimite($venta)->format('d/m/Y').'.',
            $pedido->solicitudesDevolucion()->where('estado', SolicitudDevolucionPedido::ESTADO_PENDIENTE)->exists() => self::MENSAJE_PENDIENTE,
            default => null,
        };
    }

    /**
     * Guarda la solicitud y pide el reembolso a Mercado Pago.
     *
     * @param  array{motivo: string, lineas: list<array{venta_detalle_id: int, cantidad: string, destino: ?string}>}  $datos
     * @param  string  $clave  UUID del formulario: repetir el envío no crea otra devolución.
     *
     * @throws ValidationException Si no se admite la devolución o Mercado Pago la rechaza.
     */
    public function solicitar(
        Pedido $pedido,
        array $datos,
        string $clave,
        User $user,
        User $autorizador,
        ?string $ip = null,
        ?string $userAgent = null,
    ): SolicitudDevolucionPedido {
        abort_unless($autorizador->esAdministrador(), 403);

        $solicitadas = collect($datos['lineas'])
            ->filter(fn (array $linea): bool => (float) $linea['cantidad'] > 0)
            ->values();

        if ($solicitadas->isEmpty()) {
            throw ValidationException::withMessages(['lineas' => 'Indica la cantidad a devolver de al menos una línea.']);
        }

        $solicitud = DB::transaction(function () use ($pedido, $datos, $solicitadas, $clave, $user, $autorizador, $ip, $userAgent): SolicitudDevolucionPedido {
            $bloqueado = Pedido::query()->whereKey($pedido->getKey())->lockForUpdate()->firstOrFail();

            if (SolicitudDevolucionPedido::query()->where('clave', $clave)->exists()) {
                throw ValidationException::withMessages(['lineas' => 'Este formulario ya se envió. Revisa las devoluciones del pedido antes de registrar otra.']);
            }

            $pago = $bloqueado->pagoEnLinea()->lockForUpdate()->first();
            $venta = Venta::query()->whereKey($bloqueado->venta_id)->lockForUpdate()->first();
            $impedimento = $this->impedimento($bloqueado, $venta, $pago);

            if ($impedimento !== null) {
                throw ValidationException::withMessages(['lineas' => $impedimento]);
            }

            $lineas = $this->devolucionService->calcularLineas($venta, $solicitadas);
            $monto = array_sum(array_column($lineas, 'monto'));

            if ($monto <= 0 || $this->reembolsadoCentavos($venta) + $monto > $pago->monto) {
                throw ValidationException::withMessages(['lineas' => 'El importe a reembolsar no es válido para el pago de este pedido.']);
            }

            $solicitud = $bloqueado->solicitudesDevolucion()->create([
                'clave' => $clave,
                'estado' => SolicitudDevolucionPedido::ESTADO_PENDIENTE,
                'monto' => $monto,
                'motivo' => trim($datos['motivo']),
                'lineas' => array_map(fn (array $linea): array => [
                    'venta_detalle_id' => $linea['detalle']->id,
                    'milesimas' => $linea['milesimas'],
                    'destino' => $linea['destino'],
                    'monto' => $linea['monto'],
                ], $lineas),
                'usuario_id' => $user->id,
                'autorizado_por' => $autorizador->id,
            ]);
            $this->auditar('pedido_devolucion_solicitada', $solicitud, $user, $ip, $userAgent);

            return $solicitud;
        }, attempts: 3);

        return $this->procesar($solicitud, $user, $ip, $userAgent);
    }

    /**
     * Comprueba una solicitud pendiente y, solo si consta que el reembolso no
     * se hizo, lo vuelve a pedir con la misma clave.
     *
     * @throws ValidationException Si Mercado Pago la rechaza.
     */
    public function procesar(SolicitudDevolucionPedido $solicitud, User $user, ?string $ip = null, ?string $userAgent = null): SolicitudDevolucionPedido
    {
        return $this->conBloqueo($solicitud, function (SolicitudDevolucionPedido $actual) use ($user, $ip, $userAgent): SolicitudDevolucionPedido {
            $pago = $this->pagoDe($actual);

            try {
                $resultado = $this->evaluar($actual, $pago);
            } catch (Throwable $exception) {
                $this->reportarFallo($exception);

                return $actual->enviada_at === null
                    ? $this->rechazar($actual, 'No se pudo consultar Mercado Pago, así que no se reembolsó nada. Inténtalo de nuevo en unos minutos.', $user, $ip, $userAgent)
                    : $actual;
            }

            if ($resultado === self::CONFIRMADO) {
                return $this->pedidoPagoProcessor->acreditarSolicitud($actual, $ip, $userAgent);
            }

            if ($resultado === self::EXTERNO) {
                return $this->rechazar($actual, 'Mercado Pago ya registra otro reembolso de este pago que no está en el sistema. No se reembolsó nada; un administrador debe revisarlo en el panel de Mercado Pago.', $user, $ip, $userAgent);
            }

            if ($resultado === self::INDETERMINADO) {
                return $actual->enviada_at === null
                    ? $this->rechazar($actual, 'Mercado Pago no permite confirmar el estado de este pago ahora. No se reembolsó nada; inténtalo más tarde.', $user, $ip, $userAgent)
                    : $actual;
            }

            if (! $this->marcarEnviada($actual)) {
                return $actual->enviada_at === null
                    ? $this->rechazar($actual, 'El pago de este pedido dejó de estar aprobado en Mercado Pago. No se reembolsó nada.', $user, $ip, $userAgent)
                    : $actual;
            }

            return $this->enviar($actual, $pago, $user, $ip, $userAgent);
        });
    }

    /**
     * Concluye una solicitud pendiente si Mercado Pago ya confirma el
     * reembolso. Nunca lo solicita: la usa el aviso de Mercado Pago.
     */
    public function conciliarPago(PagoEnLinea $pago): void
    {
        if ($pago->pagable_type !== (new Pedido)->getMorphClass()) {
            return;
        }

        $solicitud = SolicitudDevolucionPedido::query()
            ->where('pedido_id', $pago->pagable_id)
            ->where('estado', SolicitudDevolucionPedido::ESTADO_PENDIENTE)
            ->whereNotNull('enviada_at')
            ->first();

        if ($solicitud === null) {
            return;
        }

        $this->conBloqueo($solicitud, function (SolicitudDevolucionPedido $actual) use ($pago): SolicitudDevolucionPedido {
            return $this->evaluar($actual, $pago) === self::CONFIRMADO
                ? $this->pedidoPagoProcessor->acreditarSolicitud($actual)
                : $actual;
        });
    }

    /**
     * Resolución manual de un Administrador que ya revisó el panel de Mercado
     * Pago. Si la API contradice lo indicado, prevalece la API.
     *
     * @throws ValidationException
     */
    public function resolver(
        SolicitudDevolucionPedido $solicitud,
        bool $reembolsada,
        User $administrador,
        ?string $ip = null,
        ?string $userAgent = null,
    ): SolicitudDevolucionPedido {
        abort_unless($administrador->esAdministrador(), 403);

        return $this->conBloqueo($solicitud, function (SolicitudDevolucionPedido $actual) use ($reembolsada, $administrador, $ip, $userAgent): SolicitudDevolucionPedido {
            try {
                $resultado = $this->evaluar($actual, $this->pagoDe($actual));
            } catch (Throwable $exception) {
                $this->reportarFallo($exception);

                throw ValidationException::withMessages(['devolucion' => 'No se pudo consultar Mercado Pago. Inténtalo de nuevo en unos minutos.']);
            }

            if ($reembolsada && $resultado === self::NO_REALIZADO) {
                throw ValidationException::withMessages(['devolucion' => 'Mercado Pago indica que este reembolso no se hizo. Usa «Comprobar reembolso».']);
            }

            if (! $reembolsada && $resultado === self::CONFIRMADO) {
                throw ValidationException::withMessages(['devolucion' => 'Mercado Pago indica que este reembolso sí se hizo. Usa «Comprobar reembolso».']);
            }

            $this->auditar('pedido_devolucion_resuelta_manual', $actual, $administrador, $ip, $userAgent, ['reembolsada' => $reembolsada]);

            if ($reembolsada) {
                return $this->pedidoPagoProcessor->acreditarSolicitud($actual, $ip, $userAgent);
            }

            $this->marcarRechazada($actual, $administrador, $ip, $userAgent);

            return $actual->refresh();
        });
    }

    /**
     * Pide el reembolso por el importe exacto y clasifica la respuesta.
     */
    private function enviar(SolicitudDevolucionPedido $solicitud, PagoEnLinea $pago, User $user, ?string $ip, ?string $userAgent): SolicitudDevolucionPedido
    {
        $rechazoSeguro = false;

        try {
            $respuesta = $this->pagoEnLineaService->reembolsar($pago, $solicitud->monto, $solicitud->claveIdempotencia());

            if (in_array($respuesta['status'] ?? null, ['approved', 'refunded'], true)) {
                return $this->pedidoPagoProcessor->acreditarSolicitud($solicitud, $ip, $userAgent);
            }

            if (($respuesta['status'] ?? null) === 'pending') {
                return $solicitud;
            }
        } catch (RequestException $exception) {
            $this->reportarFallo($exception);
            $rechazoSeguro = $this->esRechazoDefinitivo($exception);
        } catch (Throwable $exception) {
            $this->reportarFallo($exception);
        }

        // La respuesta no confirma el reembolso: se consulta antes de concluir.
        try {
            $resultado = $this->evaluar($solicitud, $pago);
        } catch (Throwable $exception) {
            $this->reportarFallo($exception);

            return $solicitud;
        }

        if ($resultado === self::CONFIRMADO) {
            return $this->pedidoPagoProcessor->acreditarSolicitud($solicitud, $ip, $userAgent);
        }

        return $rechazoSeguro && $resultado === self::NO_REALIZADO
            ? $this->rechazar($solicitud, 'Mercado Pago rechazó el reembolso y no se devolvió dinero. Revisa el saldo de la cuenta de Mercado Pago antes de intentarlo de nuevo.', $user, $ip, $userAgent)
            : $solicitud;
    }

    /**
     * Compara lo reembolsado en Mercado Pago con lo ya registrado para saber
     * si el importe de la solicitud se devolvió.
     */
    private function evaluar(SolicitudDevolucionPedido $solicitud, PagoEnLinea $pago): string
    {
        $consulta = $this->pagoEnLineaService->consultarReembolsos($pago);
        $registrado = $this->reembolsadoCentavos(Venta::query()->findOrFail($solicitud->pedido()->value('venta_id')));
        $esperado = $registrado + $solicitud->monto;
        $enviada = $solicitud->enviada_at !== null;
        $noCoincide = $enviada ? self::INDETERMINADO : self::EXTERNO;

        if ($consulta['estado'] === 'indeterminado') {
            return self::INDETERMINADO;
        }

        if ($consulta['monto'] !== null) {
            return match (true) {
                $consulta['monto'] === $registrado => self::NO_REALIZADO,
                $enviada && $consulta['monto'] === $esperado => self::CONFIRMADO,
                default => $noCoincide,
            };
        }

        // Reembolso parcial sin importe: solo es concluyente si no había otro
        // registrado, porque antes del envío se comprobó que no hubiera ninguno.
        if ($registrado > 0) {
            return $enviada ? self::INDETERMINADO : self::NO_REALIZADO;
        }

        return $enviada && $esperado < $pago->monto ? self::CONFIRMADO : $noCoincide;
    }

    /**
     * Un error 4xx (salvo conflictos y límites) indica que no se procesó. Los
     * códigos `already_*` son ambiguos: pueden venir de un intento anterior.
     */
    private function esRechazoDefinitivo(RequestException $exception): bool
    {
        return $exception->response->clientError()
            && ! in_array($exception->response->status(), [408, 409, 425, 429], true)
            && ! str_contains($exception->response->body(), 'already');
    }

    /**
     * Total reembolsado por Mercado Pago que ya está registrado en la venta.
     */
    private function reembolsadoCentavos(Venta $venta): int
    {
        return (int) Reembolso::query()
            ->where('metodo', PedidoPagoProcessor::METODO_MERCADO_PAGO)
            ->whereHas('devolucion', fn ($query) => $query->where('venta_id', $venta->id))
            ->get(['id', 'monto'])
            ->sum(fn (Reembolso $reembolso): int => Dinero::aCentavos((string) $reembolso->getRawOriginal('monto')));
    }

    private function pagoDe(SolicitudDevolucionPedido $solicitud): PagoEnLinea
    {
        return $solicitud->pedido()->firstOrFail()->pagoEnLinea()->firstOrFail();
    }

    /**
     * Anota el envío antes de llamar a la API, si el pago sigue aprobado.
     */
    private function marcarEnviada(SolicitudDevolucionPedido $solicitud): bool
    {
        return DB::transaction(function () use ($solicitud): bool {
            $pedido = Pedido::query()->whereKey($solicitud->pedido_id)->lockForUpdate()->firstOrFail();
            $pago = $pedido->pagoEnLinea()->lockForUpdate()->firstOrFail();

            if ($pedido->estado !== Pedido::ESTADO_ENTREGADO || $pago->estado_mp !== 'approved') {
                return false;
            }

            return $solicitud->update(['enviada_at' => $solicitud->enviada_at ?? now()]);
        }, attempts: 3);
    }

    /**
     * Cierra la solicitud sin reembolso. Si entretanto un aviso de Mercado Pago
     * la acreditó, la devuelve tal cual.
     *
     * @throws ValidationException Con el motivo del rechazo.
     */
    private function rechazar(SolicitudDevolucionPedido $solicitud, string $mensaje, User $user, ?string $ip, ?string $userAgent): SolicitudDevolucionPedido
    {
        $this->marcarRechazada($solicitud, $user, $ip, $userAgent);

        if ($solicitud->refresh()->estado === SolicitudDevolucionPedido::ESTADO_ACREDITADA) {
            return $solicitud;
        }

        throw ValidationException::withMessages(['lineas' => $mensaje]);
    }

    private function marcarRechazada(SolicitudDevolucionPedido $solicitud, User $user, ?string $ip, ?string $userAgent): void
    {
        DB::transaction(function () use ($solicitud, $user, $ip, $userAgent): void {
            Pedido::query()->whereKey($solicitud->pedido_id)->lockForUpdate()->firstOrFail();
            $bloqueada = SolicitudDevolucionPedido::query()->whereKey($solicitud->getKey())->lockForUpdate()->firstOrFail();

            if (! $bloqueada->estaPendiente()) {
                return;
            }

            $bloqueada->update(['estado' => SolicitudDevolucionPedido::ESTADO_RECHAZADA, 'resuelta_at' => now()]);
            $this->auditar('pedido_devolucion_rechazada', $bloqueada, $user, $ip, $userAgent);
        }, attempts: 3);
    }

    /**
     * Ejecuta la acción con la solicitud reservada, para que dos personas o un
     * aviso simultáneo no la procesen a la vez. Si ya está resuelta u ocupada,
     * la devuelve sin cambios.
     *
     * @param  callable(SolicitudDevolucionPedido): SolicitudDevolucionPedido  $accion
     */
    private function conBloqueo(SolicitudDevolucionPedido $solicitud, callable $accion): SolicitudDevolucionPedido
    {
        $bloqueo = Cache::lock('devolucion-pedido-'.$solicitud->getKey(), self::SEGUNDOS_BLOQUEO);

        if (! $bloqueo->get()) {
            return $solicitud->refresh();
        }

        try {
            $solicitud->refresh();

            return $solicitud->estaPendiente() ? $accion($solicitud) : $solicitud;
        } finally {
            $bloqueo->release();
        }
    }

    /**
     * Registra el fallo sin datos de la respuesta de Mercado Pago.
     */
    private function reportarFallo(Throwable $exception): void
    {
        Log::warning('Falló la comunicación con Mercado Pago durante una devolución.', [
            'error' => $exception::class,
            'estado_http' => $exception instanceof RequestException ? $exception->response->status() : null,
        ]);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function auditar(string $accion, SolicitudDevolucionPedido $solicitud, User $user, ?string $ip, ?string $userAgent, array $extra = []): void
    {
        $this->auditoriaService->registrar(
            $accion,
            'pedido',
            (int) $solicitud->pedido_id,
            null,
            [
                'solicitud_id' => $solicitud->id,
                'total' => Dinero::deCentavos($solicitud->monto),
                'autorizado_por' => $solicitud->autorizado_por,
                ...$extra,
            ],
            $user->id,
            $ip,
            $userAgent,
        );
    }
}
