<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarPedidosRequest;
use App\Models\Pedido;
use App\Services\DevolucionPedidoService;
use App\Services\PedidoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PedidoController extends Controller
{
    public function __construct(private PedidoService $pedidoService) {}

    public function index(FiltrarPedidosRequest $request): View
    {
        return view('portal.pedidos.index', [
            ...$request->contextoVista(),
            'estados' => FiltrarPedidosRequest::ESTADOS,
            'filtroEstados' => collect(FiltrarPedidosRequest::ESTADOS)->mapWithKeys(fn (string $estado): array => [$estado => ucfirst(str_replace('_', ' ', $estado))])->all(),
            'pedidos' => $this->pedidoService->listarParaPersonal($request->filtros()),
        ]);
    }

    public function show(Pedido $pedido, DevolucionPedidoService $devolucionPedidoService): View
    {
        $pedido = $this->pedidoService->pedidoParaPersonal((int) $pedido->getKey());

        return view('portal.pedidos.show', [
            'pedido' => $pedido,
            'admiteDevolucion' => $devolucionPedidoService->impedimento($pedido, $pedido->venta, $pedido->pagoEnLinea) === null,
        ]);
    }

    public function marcarListo(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->pedidoService->marcarListo(
            (int) $pedido->getKey(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.pedidos.show', $pedido)
            ->with('success', 'Pedido '.$pedido->folio.' listo para recoger.');
    }

    public function entregar(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->pedidoService->entregar(
            (int) $pedido->getKey(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.pedidos.show', $pedido)
            ->with('success', 'Pedido '.$pedido->folio.' entregado.');
    }

    public function cancelar(Request $request, Pedido $pedido): RedirectResponse
    {
        $this->pedidoService->cancelar(
            (int) $pedido->getKey(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.pedidos.show', $pedido)
            ->with('success', 'Pedido '.$pedido->folio.' cancelado; se liberaron las existencias.');
    }

    public function reembolsar(Request $request, Pedido $pedido): RedirectResponse
    {
        abort_unless($request->user()->esAdministrador(), 403);

        $this->pedidoService->reembolsar(
            (int) $pedido->getKey(),
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.pedidos.show', $pedido)
            ->with('success', 'Reembolso del pedido '.$pedido->folio.' procesado.');
    }
}
