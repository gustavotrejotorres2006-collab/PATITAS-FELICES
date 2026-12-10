<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Models\Producto;
use App\Services\TiendaService;
use Illuminate\View\View;

class TiendaController extends Controller
{
    public function index(TiendaService $tiendaService): View
    {
        return view('cliente.tienda.index', $tiendaService->catalogo());
    }

    public function show(Producto $producto, TiendaService $tiendaService): View
    {
        $producto = $tiendaService->productoPublicado($producto);
        $existencias = $tiendaService->existenciasDelCarrito([$producto->id]);

        return view('cliente.tienda.show', [
            'producto' => $producto,
            'existencia' => $existencias[$producto->id] ?? 0,
        ]);
    }
}
