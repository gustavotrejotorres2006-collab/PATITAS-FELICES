<?php

namespace App\Http\Controllers;

use App\Models\WebhookMercadoPago;
use App\Services\Pagos\FirmaWebhookMercadoPago;
use App\Services\Pagos\PagoEnLineaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class WebhookMercadoPagoController extends Controller
{
    /**
     * Verifica, registra y procesa una notificación firmada de Mercado Pago.
     */
    public function __invoke(
        Request $request,
        FirmaWebhookMercadoPago $firma,
        PagoEnLineaService $pagoEnLinea,
    ): JsonResponse {
        $requestId = $request->header('x-request-id');
        $dataId = $this->dataId($request);
        $tipoValor = $request->input('type');
        $tipo = is_string($tipoValor) ? Str::limit($tipoValor, 100, '') : 'desconocido';

        if (! $firma->validar($request->header('x-signature'), $requestId, $dataId)) {
            return response()->json(['message' => 'Firma de notificación inválida.'], 401);
        }

        $webhook = WebhookMercadoPago::query()->firstOrCreate(
            ['request_id' => $requestId],
            [
                'tipo' => $tipo,
                'data_id' => $dataId,
                'firma_valida' => true,
            ],
        );

        if ($webhook->procesado_at !== null) {
            return response()->json(['recibido' => true]);
        }

        $resultado = $tipo === 'payment' && preg_match('/^[0-9]{1,30}$/', (string) $dataId) === 1
            ? $pagoEnLinea->procesarNotificacion((string) $dataId)
            : 'evento_ignorado';

        $webhook->forceFill([
            'firma_valida' => true,
            'procesado_at' => now(),
            'resultado' => $resultado,
        ])->save();

        return response()->json(['recibido' => true]);
    }

    /**
     * Obtiene `data.id` tal como lo firma Mercado Pago: primero de la query
     * (`?data.id=`, que PHP recibe como `data_id`) y, si falta, del cuerpo.
     * Los identificadores alfanuméricos se pasan a minúsculas, como indica
     * Mercado Pago para el manifiesto de la firma.
     */
    private function dataId(Request $request): ?string
    {
        $valor = $request->query('data_id');

        if (! is_string($valor) || $valor === '') {
            $valor = $request->input('data.id');
        }

        if (! is_string($valor) && ! is_int($valor)) {
            return null;
        }

        $dataId = (string) $valor;

        return preg_match('/^[a-zA-Z0-9]+$/', $dataId) === 1 ? strtolower($dataId) : $dataId;
    }
}
