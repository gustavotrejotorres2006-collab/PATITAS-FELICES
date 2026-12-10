<?php

namespace App\Services\Pagos;

/**
 * Verifica la firma HMAC de las notificaciones de Mercado Pago.
 */
class FirmaWebhookMercadoPago
{
    /**
     * Ventana máxima de antigüedad o adelanto de la firma.
     */
    private const TOLERANCIA_SEGUNDOS = 300;

    /**
     * Valida `x-signature` usando el manifiesto definido por Mercado Pago.
     */
    public function validar(?string $firma, ?string $requestId, ?string $dataId): bool
    {
        $secreto = config('mercadopago.webhook_secret');

        if (! is_string($secreto) || $secreto === ''
            || $firma === null || strlen($firma) > 1024
            || $requestId === null || $requestId === '' || strlen($requestId) > 255
            || preg_match('/[\r\n]/', $requestId) === 1
            || $dataId === null || $dataId === '' || strlen($dataId) > 100
            || preg_match('/[\r\n;]/', $dataId) === 1) {
            return false;
        }

        $componentes = $this->componentes($firma);
        $timestamp = $componentes['ts'] ?? null;
        $firmaV1 = $componentes['v1'] ?? null;

        if (! is_string($timestamp) || preg_match('/^[0-9]{1,13}$/', $timestamp) !== 1
            || ! is_string($firmaV1) || preg_match('/^[a-fA-F0-9]{64}$/', $firmaV1) !== 1
            || abs(now()->timestamp - $this->segundos($timestamp)) > self::TOLERANCIA_SEGUNDOS) {
            return false;
        }

        $manifiesto = "id:{$dataId};request-id:{$requestId};ts:{$timestamp};";
        $esperada = hash_hmac('sha256', $manifiesto, $secreto);

        return hash_equals($esperada, strtolower($firmaV1));
    }

    /**
     * Convierte `ts` a segundos: Mercado Pago puede enviarlo en segundos o en
     * milisegundos (13 dígitos). Solo se usa para la tolerancia; el
     * manifiesto firma el valor original.
     */
    private function segundos(string $timestamp): int
    {
        return strlen($timestamp) === 13 ? intdiv((int) $timestamp, 1000) : (int) $timestamp;
    }

    /**
     * Obtiene `ts` y `v1` y rechaza componentes duplicados o mal formados.
     *
     * @return array{ts?: string, v1?: string}
     */
    private function componentes(string $firma): array
    {
        $componentes = [];

        foreach (explode(',', $firma) as $parte) {
            $par = explode('=', trim($parte), 2);

            if (count($par) !== 2 || ! in_array($par[0], ['ts', 'v1'], true) || isset($componentes[$par[0]])) {
                return [];
            }

            $componentes[$par[0]] = $par[1];
        }

        return $componentes;
    }
}
