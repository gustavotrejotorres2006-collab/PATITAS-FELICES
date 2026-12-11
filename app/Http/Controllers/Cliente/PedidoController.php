<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Services\PedidoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use LogicException;

class PedidoController extends Controller
{
    public function index(Request $request, PedidoService $pedidoService): View
    {
        return view('cliente.pedidos.index', [
            'pedidos' => $pedidoService->pedidosDelCliente($request->user()),
        ]);
    }

    public function show(Request $request, int $pedido, PedidoService $pedidoService): View
    {
        return view('cliente.pedidos.show', [
            'pedido' => $pedidoService->pedidoDelCliente($request->user(), $pedido),
        ]);
    }

    public function store(Request $request, PedidoService $pedidoService): RedirectResponse
    {
        $carrito = $request->session()->get('carrito', []);

        if (! is_array($carrito)) {
            throw new LogicException('El carrito de la sesión no tiene un formato válido.');
        }

        $pedido = $pedidoService->crear($request->user(), $carrito);
        $initPoint = $pedido->pagoEnLinea?->payload_resumen['init_point'] ?? null;

        if (! is_string($initPoint)) {
            throw new LogicException('El pedido no tiene una URL de Checkout válida.');
        }

        $request->session()->forget('carrito');

        return redirect()->away($initPoint);
    }

    public function pagar(Request $request, int $pedido, PedidoService $pedidoService): RedirectResponse
    {
        $pago = $pedidoService->crearPreferencia($request->user(), $pedido);
        $initPoint = $pago->payload_resumen['init_point'] ?? null;

        if (! is_string($initPoint)) {
            throw new LogicException('El pedido no tiene una URL de Checkout válida.');
        }

        return redirect()->away($initPoint);
    }
}
