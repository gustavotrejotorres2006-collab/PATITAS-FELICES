<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\FiltrarTiendaRequest;
use App\Models\Producto;
use App\Services\TiendaService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TiendaController extends Controller
{
    /**
     * Catálogo con búsqueda, categoría, rango de precio, disponibilidad,
     * orden y paginación; recibe además el contexto común de listados.
     */
    public function index(FiltrarTiendaRequest $request, TiendaService $tiendaService): View
    {
        return view('cliente.tienda.index', [
            ...$request->contextoVista(),
            ...$tiendaService->catalogo($request->filtros()),
            ...$tiendaService->opcionesFiltros(),
            'carrito' => (array) $request->session()->get('carrito', []),
        ]);
    }

    public function show(Request $request, Producto $producto, TiendaService $tiendaService): View
    {
        $producto = $tiendaService->productoPublicado($producto);
        $existencias = $tiendaService->existenciasDelCarrito([$producto->id]);

        return view('cliente.tienda.show', [
            'producto' => $producto,
            'existencia' => $existencias[$producto->id] ?? 0,
            'carrito' => (array) $request->session()->get('carrito', []),
        ]);
    }
}
