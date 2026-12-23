<?php

namespace App\Services\Pagos;

use App\Models\Auditoria;
use App\Models\PagoEnLinea;
use App\Services\AuditoriaService;
use App\Services\Dinero;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use UnexpectedValueException;

class PagoEnLineaService
{
    /**
     * Resultado de notificación cuando no existe un pago local asociado.
     */
    public const RESULTADO_DESCONOCIDO = 'pago_desconocido';

    /**
     * Resultado de notificación cuando el importe o la moneda no coinciden.
     */
    public const RESULTADO_IMPORTE_MONEDA_INVALIDOS = 'monto_moneda_invalido';

    /**
     * Resultado de notificación ya aplicada anteriormente.
     */
    public const RESULTADO_SIN_CAMBIOS = 'sin_cambios';

    /**
     * Resultado de notificación obsoleta respecto al estado terminal local.
     */
    public const RESULTADO_TRANSICION_IGNORADA = 'transicion_ignorada';

    /**
     * Resultado de notificación de otro pago cuando el pago local ya se cobró.
     */
    public const RESULTADO_PAGO_ID_DISTINTO = 'pago_id_distinto';

    /**
     * Resultado de notificación de una orden distinta de la registrada.
     */
    public const RESULTADO_ORDEN_DISTINTA = 'orden_distinta';

    /**
     * Resultado de un aviso `payment` sobre un pago local cobrado por orden;
     * ese cobro se aplica únicamente con el aviso `order`.
     */
    public const RESULTADO_PAGO_DE_ORDEN_IGNORADO = 'pago_de_orden_ignorado';

    /**
     * Estados locales en los que el dinero ya se cobró (o se cobró y después
     * se reembolsó o contracargó): el identificador de Mercado Pago queda fijo
     * y otro intento de pago no puede sustituirlo.
     *
     * Los intentos `rejected`, `cancelled` o `pending` sí se sustituyen por un
     * intento `approved` posterior (reintento con otra tarjeta en Checkout Pro).
     *
     * @var list<string>
     */
    public const ESTADOS_CON_COBRO = ['approved', 'refunded', 'charged_back'];

    /**
     * Acción de auditoría para un segundo cobro aprobado sobre un pago local
     * ya cobrado; requiere conciliación manual (no se reembolsa en automático).
     */
    public const AUDITORIA_PAGO_DUPLICADO = 'pago_duplicado_por_conciliar';

    /**
     * El servicio de auditoría es opcional para conservar la firma usada por
     * el contenedor y las pruebas existentes; si no se recibe, se resuelve
     * desde el contenedor al momento de usarlo.
     *
     * @param  iterable<ProcesadorPagoEnLinea>  $procesadores
     */
    public function __construct(
        private MercadoPagoClient $mercadoPago,
        private iterable $procesadores,
        private ?AuditoriaService $auditoriaService = null,
    ) {}

    /**
     * Registra el pago local antes de solicitar la orden de Checkout Pro.
     *
     * El importe se recibe y se guarda en centavos. La referencia ULID y la
     * clave de idempotencia se conservan para que un reintento reutilice los
     * mismos valores.
     */
    public function registrarPago(Model $pagable, int $montoCentavos, string $moneda = 'MXN'): PagoEnLinea
    {
        $this->exigirServicioHabilitado();

        if (! $pagable->exists || $pagable->getKey() === null) {
            throw new InvalidArgumentException('El objeto pagable debe estar guardado antes de registrar el pago.');
        }

        if ($montoCentavos <= 0) {
            throw new InvalidArgumentException('El importe del pago debe ser mayor que cero.');
        }

        $moneda = strtoupper(trim($moneda));

        if (preg_match('/^[A-Z]{3}$/', $moneda) !== 1) {
            throw new InvalidArgumentException('La moneda debe ser un código ISO 4217 de tres letras.');
        }

        return DB::transaction(fn (): PagoEnLinea => PagoEnLinea::query()->create([
            'pagable_type' => $pagable->getMorphClass(),
            'pagable_id' => $pagable->getKey(),
            'external_reference' => (string) Str::ulid(),
            'estado_mp' => 'pending',
            'monto' => $montoCentavos,
            'moneda' => $moneda,
            'idempotency_key' => (string) Str::uuid(),
        ]), attempts: 3);
    }

    /**
     * Crea la orden de Checkout Pro (API de Orders) y guarda únicamente su
     * identificador y la URL oficial de redirección.
     *
     * El importe total y la referencia externa salen siempre del pago local;
     * la suma de los conceptos debe coincidir con ese importe, como exige
     * Mercado Pago. Un pago heredado que ya tiene preferencia (API de
     * Preferences) conserva su enlace mientras siga vigente.
     *
     * @param  array<string, mixed>  $datosOrden
     */
    public function crearOrden(PagoEnLinea $pago, array $datosOrden): PagoEnLinea
    {
        $this->exigirServicioHabilitado();
        $pago = PagoEnLinea::query()->findOrFail($pago->getKey());

        if ($pago->urlCheckout() !== null) {
            return $pago;
        }

        if ($pago->mp_order_id !== null) {
            return $this->recuperarUrlCheckout($pago);
        }

        $this->exigirConceptosQueSumen($datosOrden, $pago->monto);

        $respuesta = $this->mercadoPago->crearOrden(
            array_replace($datosOrden, [
                'type' => 'online',
                'processing_mode' => 'manual',
                'total_amount' => Dinero::deCentavos($pago->monto),
                'external_reference' => $pago->external_reference,
            ]),
            $pago->idempotency_key,
        );

        $orderId = $respuesta['id'] ?? null;
        $checkoutUrl = $respuesta['checkout_url'] ?? null;

        if (! is_string($orderId) || ! MercadoPagoClient::esIdentificadorOrdenValido($orderId)
            || ! is_string($checkoutUrl) || ! $this->esUrlCheckoutValida($checkoutUrl)) {
            throw new UnexpectedValueException('Mercado Pago devolvió una orden sin identificador o URL de Checkout válida.');
        }

        return DB::transaction(function () use ($pago, $orderId, $checkoutUrl): PagoEnLinea {
            $bloqueado = PagoEnLinea::query()->whereKey($pago->getKey())->lockForUpdate()->firstOrFail();

            if ($bloqueado->mp_order_id !== null && $bloqueado->mp_order_id !== $orderId) {
                throw new LogicException('La clave de idempotencia devolvió una orden distinta para el mismo pago.');
            }

            $bloqueado->forceFill([
                'mp_order_id' => $orderId,
                'payload_resumen' => [...($bloqueado->payload_resumen ?? []), 'checkout_url' => $checkoutUrl],
            ])->save();

            return $bloqueado->fresh() ?? $bloqueado;
        }, attempts: 3);
    }

    /**
     * Configuración común de Checkout Pro para la orden: las tres URL de
     * retorno apuntan a la misma ruta (que consulta siempre a Mercado Pago),
     * regreso automático solo en pagos aprobados y sin medios en
     * efectivo (`ticket`, `atm`), que tardan días y no sirven para apartar
     * un horario o una reserva de minutos.
     *
     * @return array<string, mixed>
     */
    public static function configuracionCheckout(string $urlRetorno): array
    {
        return [
            'online' => [
                'success_url' => $urlRetorno,
                'pending_url' => $urlRetorno,
                'failure_url' => $urlRetorno,
                'auto_return' => 'approved',
            ],
            'payment_method' => [
                'not_allowed_types' => ['ticket', 'atm'],
            ],
        ];
    }

    /**
     * Vigencia de una orden como duración ISO 8601 en minutos (`PT29M`) desde
     * el inicio indicado (por defecto, ahora) hasta el límite, redondeada hacia
     * abajo para que la orden venza antes que la retención local; como mínimo
     * un minuto.
     *
     * Se pasa la fecha de registro del pago local como inicio para que un
     * reintento envíe exactamente el mismo cuerpo con la misma clave de
     * idempotencia.
     */
    public static function vigenciaHasta(CarbonInterface $limite, ?CarbonInterface $desde = null): string
    {
        $minutos = intdiv(max(0, (int) ($desde ?? now())->diffInSeconds($limite, false)), 60);

        return 'PT'.max(1, $minutos).'M';
    }

    /**
     * Recupera la URL de Checkout de una orden ya registrada sin ella (por
     * ejemplo, si la respuesta de creación se perdió y luego llegó su aviso).
     */
    private function recuperarUrlCheckout(PagoEnLinea $pago): PagoEnLinea
    {
        $orden = $this->mercadoPago->obtenerOrden((string) $pago->mp_order_id);
        $checkoutUrl = $orden['checkout_url'] ?? null;

        if ($orden === null || strcasecmp((string) ($orden['id'] ?? ''), (string) $pago->mp_order_id) !== 0
            || ! is_string($checkoutUrl) || ! $this->esUrlCheckoutValida($checkoutUrl)) {
            throw new UnexpectedValueException('No se pudo recuperar la URL de Checkout de la orden registrada.');
        }

        return DB::transaction(function () use ($pago, $checkoutUrl): PagoEnLinea {
            $bloqueado = PagoEnLinea::query()->whereKey($pago->getKey())->lockForUpdate()->firstOrFail();

            if ($bloqueado->urlCheckout() === null) {
                $bloqueado->forceFill([
                    'payload_resumen' => [...($bloqueado->payload_resumen ?? []), 'checkout_url' => $checkoutUrl],
                ])->save();
            }

            return $bloqueado->fresh() ?? $bloqueado;
        }, attempts: 3);
    }

    /**
     * Consulta una orden en Mercado Pago y aplica, pago por pago, la misma
     * transición idempotente que los avisos heredados de tipo `payment`.
     *
     * @return string Resultado para registrar en la bitácora del webhook.
     */
    public function procesarNotificacionOrden(string $orderId, ?string $referenciaEsperada = null): string
    {
        $this->exigirServicioHabilitado();
        $orden = $this->mercadoPago->obtenerOrden($orderId);

        if ($orden === null) {
            return self::RESULTADO_DESCONOCIDO;
        }

        $idConsultado = $orden['id'] ?? null;

        if (! is_string($idConsultado) || strcasecmp($idConsultado, $orderId) !== 0) {
            throw new UnexpectedValueException('El identificador de orden consultado no coincide con la respuesta de Mercado Pago.');
        }

        $externalReference = $orden['external_reference'] ?? null;
        $currency = $orden['currency'] ?? null;
        $estadoOrden = $orden['status'] ?? null;

        if (! is_string($externalReference) || $externalReference === ''
            || ! is_string($currency) || ! is_string($estadoOrden)) {
            throw new UnexpectedValueException('Mercado Pago devolvió datos de orden incompletos.');
        }

        if ($referenciaEsperada !== null && ! hash_equals($referenciaEsperada, $externalReference)) {
            return self::RESULTADO_DESCONOCIDO;
        }

        $vinculo = $this->vincularOrden($externalReference, $idConsultado);

        if ($vinculo !== null) {
            return $vinculo;
        }

        $pagos = $orden['transactions']['payments'] ?? [];

        if (! is_array($pagos) || $pagos === []) {
            return self::RESULTADO_SIN_CAMBIOS;
        }

        $detalles = [];

        foreach ($pagos as $pagoOrden) {
            if (! is_array($pagoOrden) || ! is_string($pagoOrden['id'] ?? null)
                || preg_match('/^[A-Za-z0-9]{1,64}$/', $pagoOrden['id']) !== 1) {
                throw new UnexpectedValueException('Mercado Pago devolvió un pago de orden sin identificador válido.');
            }

            $detalles[] = $this->detalleDePagoDeOrden($pagoOrden, $estadoOrden, $externalReference, $currency);
        }

        // Si la orden ya tiene un intento cobrado, los rechazados, cancelados o
        // pendientes de la misma orden se descartan: aplicarlos primero
        // liberaría el horario o la reserva antes de confirmar el cobro.
        $conCobro = array_values(array_filter(
            $detalles,
            fn (array $detalle): bool => in_array($detalle['status'], self::ESTADOS_CON_COBRO, true),
        ));

        if ($conCobro !== []) {
            $detalles = $conCobro;
        }

        $resultados = array_map(
            fn (array $detalle): string => $this->aplicarDetalle((string) $detalle['id'], $detalle),
            $detalles,
        );

        return in_array('procesado', $resultados, true) ? 'procesado' : end($resultados);
    }

    /**
     * Consulta un pago heredado (API de Preferences) y aplica su transición.
     *
     * @return string Resultado para registrar en la bitácora del webhook.
     */
    public function procesarNotificacion(string $paymentId, ?string $referenciaEsperada = null): string
    {
        $this->exigirServicioHabilitado();
        $detalle = $this->mercadoPago->obtenerPago($paymentId);

        if ($detalle === null) {
            return self::RESULTADO_DESCONOCIDO;
        }

        if ((string) ($detalle['id'] ?? '') !== $paymentId) {
            throw new UnexpectedValueException('El identificador de pago consultado no coincide con la respuesta de Mercado Pago.');
        }

        return $this->aplicarDetalle($paymentId, $detalle, $referenciaEsperada, soloHeredado: true);
    }

    /**
     * Aplica la transición idempotente de un pago con el formato de `/v1/payments`.
     *
     * Con `$soloHeredado` (avisos `payment`) se ignoran los pagos locales
     * cobrados mediante una orden: Mercado Pago también puede notificar como
     * `payment` el cobro de una orden con otro identificador, y aplicarlo
     * generaría un falso cobro duplicado frente al aviso `order`.
     *
     * @param  array<string, mixed>  $detalle
     */
    private function aplicarDetalle(string $paymentId, array $detalle, ?string $referenciaEsperada = null, bool $soloHeredado = false): string
    {
        $externalReference = $detalle['external_reference'] ?? null;
        $status = $detalle['status'] ?? null;
        $currency = $detalle['currency_id'] ?? null;
        $amount = $detalle['transaction_amount'] ?? null;

        if (! is_string($externalReference) || $externalReference === ''
            || ! is_string($status) || $status === '' || strlen($status) > 40
            || ! is_string($currency)
            || (! is_string($amount) && ! is_int($amount) && ! is_float($amount))) {
            throw new UnexpectedValueException('Mercado Pago devolvió datos de pago incompletos.');
        }

        if ($referenciaEsperada !== null && ! hash_equals($referenciaEsperada, $externalReference)) {
            return self::RESULTADO_DESCONOCIDO;
        }

        $montoCentavos = Dinero::aCentavos((string) $amount);

        $resultado = DB::transaction(function () use ($paymentId, $externalReference, $status, $currency, $montoCentavos, $detalle, $soloHeredado): array {
            $pago = PagoEnLinea::query()
                ->where('external_reference', $externalReference)
                ->lockForUpdate()
                ->first();

            if ($pago === null) {
                return ['resultado' => self::RESULTADO_DESCONOCIDO];
            }

            // Solo los pagos con preferencia (API de Preferences) se cobran
            // fuera de una orden. Un pago del flujo de Orders sin
            // `mp_order_id` (respuesta de creación perdida) espera el aviso
            // `order` o el retorno, para no fijar un identificador numérico
            // que después no sirva para reembolsar por la orden.
            if ($soloHeredado && ($pago->mp_order_id !== null || $pago->preference_id === null)) {
                return ['resultado' => self::RESULTADO_PAGO_DE_ORDEN_IGNORADO];
            }

            if ($pago->monto !== $montoCentavos || $pago->moneda !== strtoupper($currency)) {
                Log::warning('Mercado Pago notificó un importe o moneda que no coinciden con el pago local.', [
                    'pago_en_linea_id' => $pago->id,
                    'mp_payment_id' => $paymentId,
                ]);

                return ['resultado' => self::RESULTADO_IMPORTE_MONEDA_INVALIDOS];
            }

            if ($pago->mp_payment_id !== null && $pago->mp_payment_id !== $paymentId) {
                if (in_array($pago->estado_mp, self::ESTADOS_CON_COBRO, true)) {
                    Log::warning('Mercado Pago notificó un identificador distinto para un pago local ya cobrado.', [
                        'pago_en_linea_id' => $pago->id,
                        'mp_payment_id' => $paymentId,
                    ]);

                    if ($status === 'approved') {
                        $this->auditarCobroDuplicado($pago, $paymentId);
                    }

                    return ['resultado' => self::RESULTADO_PAGO_ID_DISTINTO];
                }

                if ($status !== 'approved' && ! in_array($pago->estado_mp, ['rejected', 'cancelled'], true)) {
                    Log::info('Se ignoró la notificación de otro intento mientras el intento vigente sigue en proceso.', [
                        'pago_en_linea_id' => $pago->id,
                        'estado_local' => $pago->estado_mp,
                        'estado_recibido' => $status,
                    ]);

                    return ['resultado' => self::RESULTADO_TRANSICION_IGNORADA];
                }
            }

            $accion = match ($status) {
                'approved' => 'aprobado',
                'rejected', 'cancelled' => 'rechazado',
                'refunded' => 'reembolsado',
                'charged_back' => 'contracargo',
                default => null,
            };
            $procesador = $accion === null ? null : $this->procesadorPara($pago->pagable_type);

            if ($pago->mp_payment_id === $paymentId && $pago->estado_mp === $status) {
                if ($procesador === null || $pago->dominio_procesado_at !== null) {
                    return ['resultado' => self::RESULTADO_SIN_CAMBIOS];
                }

                return [
                    'resultado' => 'procesado',
                    'pago_id' => (int) $pago->getKey(),
                    'accion' => $accion,
                    'procesador' => $procesador,
                    'estado' => $status,
                ];
            }

            if ($pago->mp_payment_id === $paymentId
                && in_array($pago->estado_mp, ['approved', 'rejected', 'cancelled', 'refunded', 'charged_back'], true)
                && ! ($pago->estado_mp === 'approved' && in_array($status, ['refunded', 'charged_back'], true))) {
                Log::info('Se ignoró una transición de Mercado Pago que contradice un estado terminal local.', [
                    'pago_en_linea_id' => $pago->id,
                    'estado_local' => $pago->estado_mp,
                    'estado_recibido' => $status,
                ]);

                return ['resultado' => self::RESULTADO_TRANSICION_IGNORADA];
            }

            $pago->forceFill([
                'mp_payment_id' => $paymentId,
                'estado_mp' => $status,
                'payload_resumen' => [...($pago->payload_resumen ?? []), ...$this->resumenSeguro($detalle)],
                'aprobado_at' => $status === 'approved' ? ($pago->aprobado_at ?? now()) : $pago->aprobado_at,
                'reembolsado_at' => $status === 'refunded' ? ($pago->reembolsado_at ?? now()) : $pago->reembolsado_at,
                'dominio_procesado_at' => $procesador === null ? now() : null,
            ])->save();

            if ($procesador === null) {
                return ['resultado' => 'procesado'];
            }

            return [
                'resultado' => 'procesado',
                'pago_id' => (int) $pago->getKey(),
                'accion' => $accion,
                'procesador' => $procesador,
                'estado' => $status,
            ];
        }, attempts: 3);

        if (isset($resultado['procesador'])) {
            /** @var PagoEnLinea $pagoActualizado */
            $pagoActualizado = PagoEnLinea::query()->findOrFail($resultado['pago_id']);

            match ($resultado['accion']) {
                'aprobado' => $resultado['procesador']->aprobado($pagoActualizado),
                'rechazado' => $resultado['procesador']->rechazado($pagoActualizado),
                'reembolsado' => $resultado['procesador']->reembolsado($pagoActualizado),
                'contracargo' => $resultado['procesador']->contracargo($pagoActualizado),
                default => null,
            };

            DB::transaction(function () use ($resultado): void {
                $pago = PagoEnLinea::query()->whereKey($resultado['pago_id'])->lockForUpdate()->firstOrFail();

                if ($pago->estado_mp === $resultado['estado'] && $pago->dominio_procesado_at === null) {
                    $pago->forceFill(['dominio_procesado_at' => now()])->save();
                }
            }, attempts: 3);
        }

        return $resultado['resultado'];
    }

    /**
     * Solicita un reembolso a Mercado Pago con la clave idempotente del intento.
     *
     * @return array<string, mixed>
     */
    public function reembolsar(PagoEnLinea $pago, ?int $montoCentavos, string $idempotencyKey): array
    {
        $this->exigirServicioHabilitado();

        if ($pago->mp_payment_id === null) {
            throw new LogicException('No se puede reembolsar un pago que todavía no tiene identificador de Mercado Pago.');
        }

        return $this->mercadoPago->reembolsar($pago->mp_order_id, $pago->mp_payment_id, $montoCentavos, $idempotencyKey);
    }

    /**
     * Consulta en Mercado Pago cuánto se ha reembolsado de un pago cobrado.
     *
     * - `ninguno`: el cobro está íntegro.
     * - `parcial`: con `monto` en centavos si la API lo detalla; NULL si solo
     *   informa que hubo un reembolso parcial (la consulta de una orden no
     *   garantiza `transactions.refunds[]`).
     * - `total`: se reembolsó todo.
     * - `indeterminado`: hay un reembolso en proceso, un contracargo o un
     *   estado que no permite concluir.
     *
     * @return array{estado: 'ninguno'|'parcial'|'total'|'indeterminado', monto: ?int}
     */
    public function consultarReembolsos(PagoEnLinea $pago): array
    {
        $this->exigirServicioHabilitado();

        if ($pago->mp_payment_id === null) {
            throw new LogicException('El pago no tiene identificador de Mercado Pago.');
        }

        [$estado, $detalles, $reembolsos, $acumulado] = $pago->mp_order_id !== null
            ? $this->reembolsosDeOrden($pago)
            : $this->reembolsosDePagoHeredado($pago);

        if ($estado === 'refunded') {
            return ['estado' => 'total', 'monto' => $pago->monto];
        }

        if ($estado !== 'approved') {
            return ['estado' => 'indeterminado', 'monto' => null];
        }

        $suma = 0;

        foreach ($reembolsos as $reembolso) {
            $estadoReembolso = is_array($reembolso) ? ($reembolso['status'] ?? null) : null;

            if (in_array($estadoReembolso, ['failed', 'rejected', 'canceled', 'cancelled'], true)) {
                continue;
            }

            if (! in_array($estadoReembolso, ['processed', 'approved', 'refunded'], true)) {
                return ['estado' => 'indeterminado', 'monto' => null];
            }

            $suma += $this->centavosDeApi($reembolso['amount'] ?? null);
        }

        $suma = $acumulado ?? $suma;

        if ($suma >= $pago->monto) {
            return ['estado' => 'total', 'monto' => $pago->monto];
        }

        if ($suma > 0) {
            return ['estado' => 'parcial', 'monto' => $suma];
        }

        return array_intersect($detalles, ['partially_refunded', 'refunded']) !== []
            ? ['estado' => 'parcial', 'monto' => null]
            : ['estado' => 'ninguno', 'monto' => 0];
    }

    /**
     * Estado del cobro, detalles de estado, reembolsos e importe acumulado (si
     * la API lo informa) de una orden.
     *
     * @return array{0: string, 1: list<mixed>, 2: array<mixed>, 3: ?int}
     */
    private function reembolsosDeOrden(PagoEnLinea $pago): array
    {
        $orden = $this->mercadoPago->obtenerOrden((string) $pago->mp_order_id);
        $pagoOrden = collect($orden['transactions']['payments'] ?? [])->firstWhere('id', $pago->mp_payment_id);

        if ($orden === null || strcasecmp((string) ($orden['id'] ?? ''), (string) $pago->mp_order_id) !== 0
            || ($orden['external_reference'] ?? null) !== $pago->external_reference || ! is_array($pagoOrden)) {
            throw new UnexpectedValueException('Mercado Pago devolvió una orden que no corresponde al pago local.');
        }

        $detalle = $this->detalleDePagoDeOrden(
            $pagoOrden,
            is_string($orden['status'] ?? null) ? $orden['status'] : '',
            $pago->external_reference,
            $pago->moneda,
        );
        $reembolsos = array_filter(
            is_array($orden['transactions']['refunds'] ?? null) ? $orden['transactions']['refunds'] : [],
            fn (mixed $reembolso): bool => ! is_array($reembolso)
                || in_array($reembolso['transaction_id'] ?? null, [null, $pago->mp_payment_id], true),
        );
        $estado = $detalle['status'] === 'partially_refunded' ? 'approved' : $detalle['status'];

        return [$estado, [$orden['status_detail'] ?? null, $detalle['status_detail'], $pagoOrden['status']], $reembolsos, null];
    }

    /**
     * Lo mismo que {@see reembolsosDeOrden()} para un pago de la API de Preferences.
     *
     * @return array{0: string, 1: list<mixed>, 2: array<mixed>, 3: ?int}
     */
    private function reembolsosDePagoHeredado(PagoEnLinea $pago): array
    {
        $detalle = $this->mercadoPago->obtenerPago((string) $pago->mp_payment_id);

        if ($detalle === null || (string) ($detalle['id'] ?? '') !== $pago->mp_payment_id
            || ($detalle['external_reference'] ?? null) !== $pago->external_reference) {
            throw new UnexpectedValueException('Mercado Pago devolvió un pago que no corresponde al pago local.');
        }

        return [
            is_string($detalle['status'] ?? null) ? $detalle['status'] : '',
            [$detalle['status_detail'] ?? null],
            is_array($detalle['refunds'] ?? null) ? $detalle['refunds'] : [],
            isset($detalle['transaction_amount_refunded']) ? $this->centavosDeApi($detalle['transaction_amount_refunded']) : null,
        ];
    }

    private function centavosDeApi(mixed $importe): int
    {
        if (! is_string($importe) && ! is_int($importe) && ! is_float($importe)) {
            throw new UnexpectedValueException('Mercado Pago devolvió un reembolso sin importe válido.');
        }

        return Dinero::aCentavos($importe);
    }

    /**
     * Asocia la orden consultada con el pago local de su referencia externa.
     *
     * @return string|null Resultado que detiene el proceso, o NULL para seguir.
     */
    private function vincularOrden(string $externalReference, string $orderId): ?string
    {
        return DB::transaction(function () use ($externalReference, $orderId): ?string {
            $pago = PagoEnLinea::query()
                ->where('external_reference', $externalReference)
                ->lockForUpdate()
                ->first();

            if ($pago === null) {
                return self::RESULTADO_DESCONOCIDO;
            }

            if ($pago->mp_order_id === null) {
                $pago->forceFill(['mp_order_id' => $orderId])->save();

                return null;
            }

            if ($pago->mp_order_id !== $orderId) {
                Log::warning('Mercado Pago notificó una orden distinta de la registrada para el pago local.', [
                    'pago_en_linea_id' => $pago->id,
                ]);

                return self::RESULTADO_ORDEN_DISTINTA;
            }

            return null;
        }, attempts: 3);
    }

    /**
     * Traduce un pago de `transactions.payments[]` al formato de `/v1/payments`
     * que entiende {@see aplicarDetalle()}.
     *
     * Estados de Orders → estados heredados: `processed` → `approved`,
     * `failed` → `rejected`, `canceled` → `cancelled`; `refunded` y
     * `charged_back` se conservan; `created`, `processing` y `action_required`
     * quedan como `pending`. Si la orden completa ya está reembolsada o en
     * contracargo y el pago todavía figura como `processed`, prevalece la orden.
     *
     * @param  array<string, mixed>  $pagoOrden
     * @return array<string, mixed>
     */
    private function detalleDePagoDeOrden(array $pagoOrden, string $estadoOrden, string $externalReference, string $currency): array
    {
        $estadoPago = $pagoOrden['status'] ?? null;

        if (! is_string($estadoPago) || $estadoPago === '' || strlen($estadoPago) > 40) {
            throw new UnexpectedValueException('Mercado Pago devolvió un pago de orden sin estado válido.');
        }

        if ($estadoPago === 'processed' && in_array($estadoOrden, ['refunded', 'charged_back'], true)) {
            $estadoPago = $estadoOrden;
        }

        $metodo = is_array($pagoOrden['payment_method'] ?? null) ? $pagoOrden['payment_method'] : [];

        return [
            'id' => $pagoOrden['id'],
            'status' => match ($estadoPago) {
                'processed' => 'approved',
                'failed' => 'rejected',
                'canceled' => 'cancelled',
                'created', 'processing', 'action_required' => 'pending',
                default => $estadoPago,
            },
            'status_detail' => $pagoOrden['status_detail'] ?? null,
            'external_reference' => $externalReference,
            'currency_id' => $currency,
            'transaction_amount' => $pagoOrden['amount'] ?? null,
            'payment_method_id' => $metodo['id'] ?? null,
            'payment_type_id' => $metodo['type'] ?? null,
        ];
    }

    /**
     * Exige conceptos válidos cuya suma (precio × cantidad) sea el importe del
     * pago; Mercado Pago rechaza la orden si no coinciden.
     *
     * @param  array<string, mixed>  $datosOrden
     */
    private function exigirConceptosQueSumen(array $datosOrden, int $montoCentavos): void
    {
        $items = $datosOrden['items'] ?? null;

        if (! is_array($items) || $items === []) {
            throw new InvalidArgumentException('La orden debe incluir al menos un concepto.');
        }

        $suma = 0;

        foreach ($items as $item) {
            $cantidad = is_array($item) ? ($item['quantity'] ?? null) : null;
            $precio = is_array($item) ? ($item['unit_price'] ?? null) : null;

            if (! is_int($cantidad) || $cantidad < 1 || ! is_string($precio)) {
                throw new InvalidArgumentException('Cada concepto de la orden necesita cantidad entera y precio en texto.');
            }

            $suma += Dinero::aCentavos($precio) * $cantidad;
        }

        if ($suma !== $montoCentavos) {
            throw new LogicException('La suma de los conceptos no coincide con el importe del pago.');
        }
    }

    private function exigirServicioHabilitado(): void
    {
        if (! MercadoPagoClient::habilitado()) {
            abort(503, 'Pagos en línea no disponibles.');
        }
    }

    private function procesadorPara(string $tipoPagable): ProcesadorPagoEnLinea
    {
        foreach ($this->procesadores as $procesador) {
            if ($procesador->tipoPagable() === $tipoPagable) {
                return $procesador;
            }
        }

        throw new LogicException("No hay un procesador de pagos registrado para {$tipoPagable}.");
    }

    /**
     * El resumen excluye datos de titular, tarjeta y cualquier otro dato de pago.
     *
     * @param  array<string, mixed>  $detalle
     * @return array<string, mixed>
     */
    private function resumenSeguro(array $detalle): array
    {
        $campos = [
            'id',
            'status',
            'status_detail',
            'payment_method_id',
            'payment_type_id',
            'currency_id',
            'transaction_amount',
            'external_reference',
            'date_approved',
        ];

        return array_intersect_key($detalle, array_flip($campos));
    }

    /**
     * Solo se redirige al cliente a HTTPS en un dominio de Mercado Pago
     * (`mercadopago.com` o el de un país, p. ej. `mercadopago.com.mx`).
     */
    private function esUrlCheckoutValida(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https'
            && preg_match('/(^|\.)mercadopago\.com(\.(mx|ar|br|co|cl|pe|uy))?$/', $host) === 1;
    }

    /**
     * Registra en la auditoría un segundo cobro aprobado sobre un pago local
     * ya cobrado (el cliente reabrió el enlace de pago y pagó de nuevo, o un
     * intento sustituido se aprobó después) para conciliarlo manualmente.
     *
     * No reembolsa: la devolución del cobro duplicado la decide el personal.
     * Se llama dentro de la transacción que bloquea el pago local, por lo que
     * la comprobación de duplicados no compite con otra notificación.
     */
    private function auditarCobroDuplicado(PagoEnLinea $pago, string $paymentIdDuplicado): void
    {
        $yaAuditado = Auditoria::query()
            ->where('accion', self::AUDITORIA_PAGO_DUPLICADO)
            ->where('entidad', 'pago_en_linea')
            ->where('entidad_id', $pago->id)
            ->get(['datos_nuevos'])
            ->contains(fn (Auditoria $auditoria): bool => ($auditoria->datos_nuevos['mp_payment_id_duplicado'] ?? null) === $paymentIdDuplicado);

        if ($yaAuditado) {
            return;
        }

        ($this->auditoriaService ?? app(AuditoriaService::class))->registrar(
            self::AUDITORIA_PAGO_DUPLICADO,
            'pago_en_linea',
            (int) $pago->getKey(),
            null,
            [
                'pago_en_linea_id' => (int) $pago->getKey(),
                'pagable_type' => $pago->pagable_type,
                'pagable_id' => (int) $pago->pagable_id,
                'mp_payment_id' => $pago->mp_payment_id,
                'mp_payment_id_duplicado' => $paymentIdDuplicado,
                'monto' => Dinero::deCentavos($pago->monto),
            ],
            null,
            null,
            null,
        );
    }
}
