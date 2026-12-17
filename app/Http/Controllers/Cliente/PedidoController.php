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
        $conteoEstados = $pedidoService->conteoEstadosDelCliente($request->user());
        $estado = $request->string('estado')->value();

        return view('cliente.pedidos.index', [
            'pedidos' => $pedidoService->pedidosDelCliente($request->user(), isset($conteoEstados[$estado]) ? $estado : null),
            'conteoEstados' => $conteoEstados,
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
        $urlCheckout = $pedido->pagoEnLinea?->urlCheckout();

        if ($urlCheckout === null) {
            throw new LogicException('El pedido no tiene una URL de Checkout válida.');
        }

        $request->session()->forget('carrito');

        return redirect()->away($urlCheckout);
    }

    public function pagar(Request $request, int $pedido, PedidoService $pedidoService): RedirectResponse
    {
        $urlCheckout = $pedidoService->iniciarPago($request->user(), $pedido)->urlCheckout();

        if ($urlCheckout === null) {
            throw new LogicException('El pedido no tiene una URL de Checkout válida.');
        }

        return redirect()->away($urlCheckout);
    }
}
