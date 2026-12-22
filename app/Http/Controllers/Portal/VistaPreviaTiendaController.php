<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\FiltrarTiendaRequest;
use App\Models\Producto;
use App\Services\TiendaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Vista previa de la tienda para el personal: el mismo catálogo publicado que
 * ve el cliente, solo de lectura (sin carrito ni pedidos).
 */
class VistaPreviaTiendaController extends Controller
{
    public function __construct(private TiendaService $tiendaService) {}

    public function index(FiltrarTiendaRequest $request): View
    {
        return view('cliente.tienda.index', [
            ...$request->contextoVista(),
            ...$this->tiendaService->catalogo($request->filtros()),
            ...$this->tiendaService->opcionesFiltros(),
            'vistaPrevia' => true,
        ]);
    }

    public function show(Producto $producto): View
    {
        $producto = $this->tiendaService->productoPublicado($producto);

        return view('cliente.tienda.show', [
            'producto' => $producto,
            'existencia' => $this->tiendaService->existenciasDelCarrito([$producto->id])[$producto->id] ?? 0,
            'vistaPrevia' => true,
        ]);
    }

    /**
     * `/productos` lleva a cada cuenta a su catálogo: el inventario
     * (Administrador), la tienda (cliente) o la vista previa (resto del personal).
     */
    public function redirigir(Request $request): RedirectResponse
    {
        $usuario = $request->user();

        return redirect()->route(match (true) {
            $usuario->esAdministrador() => 'portal.inventario.index',
            $usuario->esPropietario() => 'cliente.tienda.index',
            default => 'portal.tienda.index',
        });
    }
}
