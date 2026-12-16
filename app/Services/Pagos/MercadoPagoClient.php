<?php

namespace App\Services\Pagos;

use App\Services\Dinero;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;
use UnexpectedValueException;

/**
 * Cliente HTTP de la API de Mercado Pago.
 *
 * Los cobros nuevos usan la API de Orders (Checkout Pro vía Orders). Las
 * operaciones sobre `/v1/payments` se conservan para los pagos creados con la
 * API de Preferences antes de la migración (avisos `payment` y reembolsos).
 */
class MercadoPagoClient
{
    /**
     * Dirección fija de la API oficial de Mercado Pago.
     */
    private const API_URL = 'https://api.mercadopago.com';

    /**
     * Estado normalizado de un reembolso acreditado.
     */
    public const REEMBOLSO_ACREDITADO = 'refunded';

    /**
     * Estado normalizado de un reembolso que Mercado Pago dejó en proceso.
     */
    public const REEMBOLSO_PENDIENTE = 'pending';

    /**
     * Indica si hay credenciales suficientes tanto para comunicarse con Mercado
     * Pago como para verificar sus notificaciones.
     */
    public static function habilitado(): bool
    {
        return filled(config('mercadopago.access_token'))
            && filled(config('mercadopago.webhook_secret'));
    }

    /**
     * Identificador de orden (p. ej. `ORD01JS…`): alfanumérico, sin separadores.
     */
    public static function esIdentificadorOrdenValido(string $orderId): bool
    {
        return preg_match('/^[A-Za-z0-9]{1,64}$/', $orderId) === 1;
    }

    /**
     * Identificador numérico de un pago heredado de la API de Preferences.
     */
    public static function esIdentificadorPagoHeredadoValido(string $paymentId): bool
    {
        return preg_match('/^[0-9]{1,30}$/', $paymentId) === 1;
    }

    /**
     * Crea una orden de Checkout Pro (`type=online`, `processing_mode=manual`).
     *
     * @param  array<string, mixed>  $orden
     * @return array<string, mixed>
     */
    public function crearOrden(array $orden, string $idempotencyKey): array
    {
        $this->validarClaveIdempotencia($idempotencyKey);

        $respuesta = $this->solicitud()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post(self::API_URL.'/v1/orders', $orden)
            ->throw();

        return $this->datosJson($respuesta);
    }

    /**
     * Consulta una orden directamente en Mercado Pago.
     *
     * @return array<string, mixed>|null NULL si la API no reconoce la orden.
     */
    public function obtenerOrden(string $orderId): ?array
    {
        $this->validarIdentificadorOrden($orderId);

        $respuesta = $this->solicitud()
            ->get(self::API_URL.'/v1/orders/'.rawurlencode($orderId));

        if ($respuesta->status() === 404) {
            return null;
        }

        return $this->datosJson($respuesta->throw());
    }

    /**
     * Consulta un pago heredado de la API de Preferences.
     *
     * @return array<string, mixed>|null NULL si la API no reconoce el pago.
     */
    public function obtenerPago(string $paymentId): ?array
    {
        $this->validarIdentificadorPagoHeredado($paymentId);

        $respuesta = $this->solicitud()
            ->get(self::API_URL.'/v1/payments/'.rawurlencode($paymentId));

        if ($respuesta->status() === 404) {
            return null;
        }

        return $this->datosJson($respuesta->throw());
    }

    /**
     * Solicita un reembolso total (monto NULL) o parcial con clave idempotente.
     *
     * Si el cobro pertenece a una orden se usa `POST /v1/orders/{id}/refund`;
     * si es un pago heredado de Preferences, `POST /v1/payments/{id}/refunds`.
     * El estado devuelto se normaliza en `status` a {@see REEMBOLSO_ACREDITADO}
     * o {@see REEMBOLSO_PENDIENTE}; cualquier otro valor se deja tal cual para
     * que el llamador lo trate como no reconocido.
     *
     * @return array<string, mixed>
     */
    public function reembolsar(?string $orderId, string $paymentId, ?int $montoCentavos, string $idempotencyKey): array
    {
        $this->validarClaveIdempotencia($idempotencyKey);

        if ($montoCentavos !== null && $montoCentavos <= 0) {
            throw new InvalidArgumentException('El monto del reembolso debe ser mayor que cero.');
        }

        return $orderId === null
            ? $this->reembolsarPagoHeredado($paymentId, $montoCentavos, $idempotencyKey)
            : $this->reembolsarOrden($orderId, $paymentId, $montoCentavos, $idempotencyKey);
    }

    /**
     * @return array<string, mixed>
     */
    private function reembolsarOrden(string $orderId, string $paymentId, ?int $montoCentavos, string $idempotencyKey): array
    {
        $this->validarIdentificadorOrden($orderId);
        $this->validarIdentificadorPagoDeOrden($paymentId);

        $solicitud = $this->solicitud()->withHeaders(['X-Idempotency-Key' => $idempotencyKey]);
        $url = self::API_URL.'/v1/orders/'.rawurlencode($orderId).'/refund';

        $respuesta = $montoCentavos === null
            ? $solicitud->send('POST', $url)
            : $solicitud->post($url, [
                'transactions' => [[
                    'id' => $paymentId,
                    'amount' => Dinero::deCentavos($montoCentavos),
                ]],
            ]);

        $datos = $this->datosJson($respuesta->throw());
        $datos['status'] = $this->estadoReembolsoDeOrden($datos, $montoCentavos);

        return $datos;
    }

    /**
     * @return array<string, mixed>
     */
    private function reembolsarPagoHeredado(string $paymentId, ?int $montoCentavos, string $idempotencyKey): array
    {
        $this->validarIdentificadorPagoHeredado($paymentId);

        $cuerpo = $montoCentavos === null
            ? []
            : ['amount' => (float) Dinero::deCentavos($montoCentavos)];

        $respuesta = $this->solicitud()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post(self::API_URL.'/v1/payments/'.rawurlencode($paymentId).'/refunds', $cuerpo)
            ->throw();

        $datos = $this->datosJson($respuesta);
        $estado = $datos['status'] ?? null;

        $datos['status'] = match ($estado) {
            'approved', 'refunded' => self::REEMBOLSO_ACREDITADO,
            'pending', 'in_process' => self::REEMBOLSO_PENDIENTE,
            default => $estado,
        };

        return $datos;
    }

    /**
     * Traduce la respuesta del reembolso de una orden a un estado normalizado.
     *
     * Un reembolso total deja la orden en `refunded`; uno parcial la deja en
     * `processed` con `status_detail=partially_refunded`. Cada reembolso queda
     * en `transactions.refunds[]` con su propio estado. En un reembolso
     * parcial solo cuenta el último registro con el mismo importe solicitado,
     * para no tomar el estado de un reembolso anterior. Un reembolso registrado
     * sin estado final se trata como pendiente (el aviso `order` lo concluye).
     *
     * @param  array<string, mixed>  $orden
     */
    private function estadoReembolsoDeOrden(array $orden, ?int $montoCentavos): ?string
    {
        $estadoOrden = $orden['status'] ?? null;
        $refunds = $orden['transactions']['refunds'] ?? [];
        $estados = [];

        if (is_array($refunds)) {
            foreach ($refunds as $refund) {
                if (! is_array($refund) || ! is_string($refund['status'] ?? null)) {
                    continue;
                }

                $importe = $refund['amount'] ?? null;

                if ($montoCentavos !== null
                    && (! is_string($importe) || preg_match('/^\d+(\.\d{1,2})?$/', $importe) !== 1
                        || Dinero::aCentavos($importe) !== $montoCentavos)) {
                    continue;
                }

                $estados[] = $refund['status'];
            }
        }

        if ($montoCentavos !== null) {
            $estados = array_slice($estados, -1);
        }

        if (array_intersect($estados, ['processing', 'in_process', 'pending']) !== []) {
            return self::REEMBOLSO_PENDIENTE;
        }

        if ($montoCentavos === null && $estadoOrden === 'refunded') {
            return self::REEMBOLSO_ACREDITADO;
        }

        if ($montoCentavos !== null && $estados === ['processed']
            && in_array($estadoOrden, ['processed', 'refunded'], true)) {
            return self::REEMBOLSO_ACREDITADO;
        }

        if ($estados !== [] && array_intersect($estados, ['failed', 'rejected', 'canceled', 'cancelled']) === []) {
            return self::REEMBOLSO_PENDIENTE;
        }

        return is_string($estadoOrden) ? $estadoOrden : null;
    }

    private function solicitud(): PendingRequest
    {
        if (! self::habilitado()) {
            abort(503, 'Pagos en línea no disponibles.');
        }

        return Http::withToken((string) config('mercadopago.access_token'))
            ->acceptJson()
            ->asJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->retry(
                2,
                100,
                fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException
                        && ($exception->response->serverError() || $exception->response->status() === 429)),
                throw: false,
            );
    }

    /**
     * @return array<string, mixed>
     */
    private function datosJson(Response $respuesta): array
    {
        $datos = $respuesta->json();

        if (! is_array($datos)) {
            throw new UnexpectedValueException('Mercado Pago devolvió una respuesta JSON no válida.');
        }

        return $datos;
    }

    private function validarClaveIdempotencia(string $idempotencyKey): void
    {
        if ($idempotencyKey === '' || strlen($idempotencyKey) > 64) {
            throw new InvalidArgumentException('La clave de idempotencia debe contener entre 1 y 64 caracteres.');
        }
    }

    private function validarIdentificadorOrden(string $orderId): void
    {
        if (! self::esIdentificadorOrdenValido($orderId)) {
            throw new InvalidArgumentException('El identificador de la orden no es válido.');
        }
    }

    private function validarIdentificadorPagoDeOrden(string $paymentId): void
    {
        if (preg_match('/^[A-Za-z0-9]{1,64}$/', $paymentId) !== 1) {
            throw new InvalidArgumentException('El identificador del pago no es válido.');
        }
    }

    private function validarIdentificadorPagoHeredado(string $paymentId): void
    {
        if (! self::esIdentificadorPagoHeredadoValido($paymentId)) {
            throw new InvalidArgumentException('El identificador del pago no es válido.');
        }
    }
}
