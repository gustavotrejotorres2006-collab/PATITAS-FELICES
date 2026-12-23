<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\StoreDevolucionPedidoRequest;
use App\Models\Pedido;
use App\Models\SolicitudDevolucionPedido;
use App\Services\AutorizacionAdministradorService;
use App\Services\DevolucionPedidoService;
use App\Services\DevolucionService;
use App\Services\Dinero;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Devoluciones de pedidos en línea ya entregados (Administrador y
 * Recepcionista; esta última con la autorización de un Administrador).
 */
class DevolucionPedidoController extends Controller
{
    public function __construct(
        private DevolucionPedidoService $devolucionPedidoService,
        private DevolucionService $devolucionService,
        private AutorizacionAdministradorService $autorizacionService,
    ) {}

    /**
     * Formulario con lo que aún se puede devolver de cada línea.
     */
    public function create(Request $request, Pedido $pedido): View
    {
        abort_if($pedido->venta_id === null, 404);

        $venta = $pedido->venta()->firstOrFail();
        $esAdministrador = $request->user()->esAdministrador();

        return view('portal.pedidos.devolucion', [
            'pedido' => $pedido,
            'venta' => $venta,
            'lineas' => $this->devolucionService->lineas($venta),
            'impedimento' => $this->devolucionPedidoService->impedimento($pedido, $venta, $pedido->pagoEnLinea()->first()),
            'fechaLimite' => $this->devolucionService->fechaLimite($venta),
            'plazoDias' => $this->devolucionService->plazoDias(),
            'clave' => (string) Str::uuid(),
            'requiereAutorizacion' => ! $esAdministrador,
            'autorizadores' => $esAdministrador ? collect() : $this->autorizacionService->autorizadores(),
        ]);
    }

    /**
     * Registra la devolución y pide el reembolso. Un error vuelve al
     * formulario sin la contraseña y con una clave nueva.
     */
    public function store(StoreDevolucionPedidoRequest $request, Pedido $pedido): RedirectResponse
    {
        try {
            $autorizador = $this->autorizacionService->autorizar(
                $request->user(),
                $request->filled('autorizador_id') ? (int) $request->validated('autorizador_id') : null,
                $request->validated('autorizador_password'),
                DevolucionService::ACCION_AUTORIZADA,
                $request->ip(),
                $request->userAgent(),
            );
            $solicitud = $this->devolucionPedidoService->solicitar(
                $pedido,
                $request->datosDevolucion(),
                (string) $request->validated('clave'),
                $request->user(),
                $autorizador,
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            return redirect()
                ->route('portal.pedidos.devoluciones.create', $pedido)
                ->withErrors($exception->errors())
                ->withInput($request->except(['_token', 'autorizador_password', 'clave']));
        }

        return $this->volverAlPedido($pedido, $solicitud);
    }

    /**
     * Comprueba una devolución pendiente y vuelve a pedir el reembolso solo si
     * consta que no se hizo.
     */
    public function comprobar(Request $request, Pedido $pedido, SolicitudDevolucionPedido $solicitud): RedirectResponse
    {
        abort_unless($solicitud->pedido_id === $pedido->id, 404);

        $solicitud = $this->devolucionPedidoService->procesar(
            $solicitud,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );
        $respuesta = $this->volverAlPedido($pedido, $solicitud);

        return $solicitud->estaPendiente()
            ? $respuesta->withErrors(['devolucion' => 'Mercado Pago todavía no confirma el reembolso. Vuelve a comprobarlo en unos minutos.'])
            : $respuesta;
    }

    /**
     * Resolución manual de un Administrador tras revisar Mercado Pago.
     */
    public function resolver(Request $request, Pedido $pedido, SolicitudDevolucionPedido $solicitud): RedirectResponse
    {
        abort_unless($request->user()->esAdministrador(), 403);
        abort_unless($solicitud->pedido_id === $pedido->id, 404);

        $datos = $request->validate(
            ['reembolsada' => ['required', 'boolean']],
            ['reembolsada.*' => 'Indica si Mercado Pago hizo el reembolso.'],
        );

        return $this->volverAlPedido($pedido, $this->devolucionPedidoService->resolver(
            $solicitud,
            (bool) $datos['reembolsada'],
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        ));
    }

    /**
     * El aviso de una solicitud pendiente lo muestra la página del pedido.
     */
    private function volverAlPedido(Pedido $pedido, SolicitudDevolucionPedido $solicitud): RedirectResponse
    {
        $respuesta = redirect()->route('portal.pedidos.show', $pedido);

        return match ($solicitud->estado) {
            SolicitudDevolucionPedido::ESTADO_ACREDITADA => $respuesta->with('success', 'Devolución del pedido '.$pedido->folio.' registrada: Mercado Pago reembolsó '.Dinero::formatear($solicitud->monto).'.'),
            SolicitudDevolucionPedido::ESTADO_RECHAZADA => $respuesta->with('success', 'Devolución del pedido '.$pedido->folio.' cerrada sin reembolso. Puedes registrar otra.'),
            default => $respuesta,
        };
    }
}
