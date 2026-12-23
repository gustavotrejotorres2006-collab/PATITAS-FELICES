<?php

namespace App\Http\Controllers;

use App\Models\PagoEnLinea;
use App\Models\WebhookMercadoPago;
use App\Services\DevolucionPedidoService;
use App\Services\Pagos\FirmaWebhookMercadoPago;
use App\Services\Pagos\MercadoPagoClient;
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
        DevolucionPedidoService $devolucionPedido,
    ): JsonResponse {
        $requestId = $request->header('x-request-id');
        $dataId = $this->dataId($request);
        $tipoValor = $request->input('type');
        $tipo = is_string($tipoValor) ? Str::limit($tipoValor, 100, '') : 'desconocido';

        if (! $firma->validar($request->header('x-signature'), $requestId, $this->dataIdParaFirma($dataId))) {
            return response()->json(['message' => 'Firma de notificación inválida.'], 401);
        }

        $webhook = WebhookMercadoPago::query()->firstOrCreate(
            ['request_id' => $requestId],
            [
                'tipo' => $tipo,
                'data_id' => $this->dataIdParaFirma($dataId),
                'firma_valida' => true,
            ],
        );

        if ($webhook->procesado_at !== null) {
            return response()->json(['recibido' => true]);
        }

        $resultado = match (true) {
            $tipo === 'order' && $dataId !== null && MercadoPagoClient::esIdentificadorOrdenValido($dataId) => $pagoEnLinea->procesarNotificacionOrden($dataId),
            $tipo === 'payment' && $dataId !== null && MercadoPagoClient::esIdentificadorPagoHeredadoValido($dataId) => $pagoEnLinea->procesarNotificacion($dataId),
            default => 'evento_ignorado',
        };

        // Un reembolso parcial no cambia el estado del pago: solo concluye la
        // devolución que lo esperaba. Si falla, se comprueba desde el pedido.
        if ($resultado !== 'evento_ignorado') {
            rescue(function () use ($tipo, $dataId, $devolucionPedido): void {
                $pago = PagoEnLinea::query()
                    ->where($tipo === 'order' ? 'mp_order_id' : 'mp_payment_id', $dataId)
                    ->first();

                if ($pago !== null) {
                    $devolucionPedido->conciliarPago($pago);
                }
            });
        }

        // `type` no forma parte del manifiesto firmado: un aviso ignorado no se
        // marca como procesado para que un reenvío con el mismo `x-request-id`
        // y otro `type` no descarte el aviso legítimo.
        $webhook->forceFill([
            'firma_valida' => true,
            'procesado_at' => $resultado === 'evento_ignorado' ? null : now(),
            'resultado' => $resultado,
        ])->save();

        return response()->json(['recibido' => true]);
    }

    /**
     * Obtiene `data.id` tal como lo envía Mercado Pago: primero de la query
     * (`?data.id=`, que PHP recibe como `data_id`) y, si falta, del cuerpo.
     * Se conserva el formato original para consultar la API (los
     * identificadores de orden distinguen mayúsculas, p. ej. `ORD01…`).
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

        return (string) $valor;
    }

    /**
     * Los identificadores alfanuméricos se pasan a minúsculas en el manifiesto
     * de la firma, como indica Mercado Pago.
     */
    private function dataIdParaFirma(?string $dataId): ?string
    {
        if ($dataId === null) {
            return null;
        }

        return preg_match('/^[a-zA-Z0-9]+$/', $dataId) === 1 ? strtolower($dataId) : $dataId;
    }
}
