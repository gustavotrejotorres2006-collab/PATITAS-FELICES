<?php

namespace App\Services\Pagos;

use App\Models\PagoEnLinea;
use App\Services\Dinero;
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
     * @param  iterable<ProcesadorPagoEnLinea>  $procesadores
     */
    public function __construct(
        private MercadoPagoClient $mercadoPago,
        private iterable $procesadores,
    ) {}

    /**
     * Registra el pago local antes de solicitar una preferencia.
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
     * Crea la preferencia Checkout Pro y guarda únicamente su identificador y
     * las URL de redirección oficiales.
     *
     * @param  array<string, mixed>  $datosPreferencia
     */
    public function crearPreferencia(PagoEnLinea $pago, array $datosPreferencia): PagoEnLinea
    {
        $this->exigirServicioHabilitado();
        $pago = PagoEnLinea::query()->findOrFail($pago->getKey());

        if ($pago->preference_id !== null) {
            return $pago;
        }

        $respuesta = $this->mercadoPago->crearPreferencia(
            array_replace($datosPreferencia, ['external_reference' => $pago->external_reference]),
            $pago->idempotency_key,
        );

        $preferenceId = $respuesta['id'] ?? null;
        $initPoint = $respuesta['init_point'] ?? null;
        $sandboxInitPoint = $respuesta['sandbox_init_point'] ?? null;

        if (! is_string($preferenceId) || $preferenceId === ''
            || ! is_string($initPoint) || ! $this->esUrlCheckoutValida($initPoint)) {
            throw new UnexpectedValueException('Mercado Pago devolvió una preferencia sin identificador o URL de Checkout válida.');
        }

        $resumen = ['init_point' => $initPoint];

        if (is_string($sandboxInitPoint) && $this->esUrlCheckoutValida($sandboxInitPoint)) {
            $resumen['sandbox_init_point'] = $sandboxInitPoint;
        }

        return DB::transaction(function () use ($pago, $preferenceId, $resumen): PagoEnLinea {
            $bloqueado = PagoEnLinea::query()->whereKey($pago->getKey())->lockForUpdate()->firstOrFail();

            if ($bloqueado->preference_id !== null && $bloqueado->preference_id !== $preferenceId) {
                throw new LogicException('La clave de idempotencia devolvió una preferencia distinta para el mismo pago.');
            }

            $bloqueado->forceFill([
                'preference_id' => $preferenceId,
                'payload_resumen' => [...($bloqueado->payload_resumen ?? []), ...$resumen],
            ])->save();

            return $bloqueado->fresh() ?? $bloqueado;
        }, attempts: 3);
    }

    /**
     * Consulta Mercado Pago y aplica la transición idempotente del pago.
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

        $resultado = DB::transaction(function () use ($paymentId, $externalReference, $status, $currency, $montoCentavos, $detalle): array {
            $pago = PagoEnLinea::query()
                ->where('external_reference', $externalReference)
                ->lockForUpdate()
                ->first();

            if ($pago === null) {
                return ['resultado' => self::RESULTADO_DESCONOCIDO];
            }

            if ($pago->monto !== $montoCentavos || $pago->moneda !== strtoupper($currency)) {
                Log::warning('Mercado Pago notificó un importe o moneda que no coinciden con el pago local.', [
                    'pago_en_linea_id' => $pago->id,
                    'mp_payment_id' => $paymentId,
                ]);

                return ['resultado' => self::RESULTADO_IMPORTE_MONEDA_INVALIDOS];
            }

            if ($pago->mp_payment_id !== null && $pago->mp_payment_id !== $paymentId) {
                Log::warning('Mercado Pago notificó un identificador distinto para el mismo pago local.', [
                    'pago_en_linea_id' => $pago->id,
                    'mp_payment_id' => $paymentId,
                ]);

                return ['resultado' => 'pago_id_distinto'];
            }

            $accion = match ($status) {
                'approved' => 'aprobado',
                'rejected', 'cancelled' => 'rechazado',
                'refunded' => 'reembolsado',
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

        return $this->mercadoPago->reembolsar($pago->mp_payment_id, $montoCentavos, $idempotencyKey);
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

    private function esUrlCheckoutValida(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && strtolower((string) parse_url($url, PHP_URL_SCHEME)) === 'https';
    }
}
