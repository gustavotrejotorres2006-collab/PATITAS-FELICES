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

class MercadoPagoClient
{
    /**
     * Dirección fija de la API oficial de Mercado Pago.
     */
    private const API_URL = 'https://api.mercadopago.com';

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
     * Crea una preferencia de Checkout Pro.
     *
     * @param  array<string, mixed>  $preferencia
     * @return array<string, mixed>
     */
    public function crearPreferencia(array $preferencia, string $idempotencyKey): array
    {
        $this->validarClaveIdempotencia($idempotencyKey);

        $respuesta = $this->solicitud()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post(self::API_URL.'/checkout/preferences', $preferencia)
            ->throw();

        return $this->datosJson($respuesta);
    }

    /**
     * Consulta siempre el estado directamente en Mercado Pago.
     *
     * @return array<string, mixed>|null NULL si la API no reconoce el pago.
     */
    public function obtenerPago(string $paymentId): ?array
    {
        $this->validarIdentificadorPago($paymentId);

        $respuesta = $this->solicitud()
            ->get(self::API_URL.'/v1/payments/'.rawurlencode($paymentId));

        if ($respuesta->status() === 404) {
            return null;
        }

        return $this->datosJson($respuesta->throw());
    }

    /**
     * Solicita un reembolso total o parcial con una clave idempotente.
     *
     * @return array<string, mixed>
     */
    public function reembolsar(string $paymentId, ?int $montoCentavos, string $idempotencyKey): array
    {
        $this->validarIdentificadorPago($paymentId);
        $this->validarClaveIdempotencia($idempotencyKey);

        if ($montoCentavos !== null && $montoCentavos <= 0) {
            throw new InvalidArgumentException('El monto del reembolso debe ser mayor que cero.');
        }

        $datos = $montoCentavos === null
            ? []
            : ['amount' => (float) Dinero::deCentavos($montoCentavos)];

        $respuesta = $this->solicitud()
            ->withHeaders(['X-Idempotency-Key' => $idempotencyKey])
            ->post(self::API_URL.'/v1/payments/'.rawurlencode($paymentId).'/refunds', $datos)
            ->throw();

        return $this->datosJson($respuesta);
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

    private function validarIdentificadorPago(string $paymentId): void
    {
        if (preg_match('/^[0-9]{1,30}$/', $paymentId) !== 1) {
            throw new InvalidArgumentException('El identificador del pago no es válido.');
        }
    }
}
