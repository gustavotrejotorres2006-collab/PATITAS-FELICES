<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CambiarEstadoCatalogoRequest;
use App\Http\Requests\Portal\ProveedorRequest;
use App\Models\Proveedor;
use App\Services\CompraService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Listado, edición y activación/desactivación de proveedores (solo
 * Administrador). El alta sigue en `InventarioController::storeProvider()`.
 * Los proveedores no se eliminan: se desactivan para conservar sus compras.
 */
class ProveedorController extends Controller
{
    public function __construct(private CompraService $compraService) {}

    public function index(): View
    {
        $proveedores = Proveedor::query()
            ->withCount('compras')
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(15);

        return view('portal.inventario.proveedores.index', compact('proveedores'));
    }

    public function edit(Proveedor $proveedor): View
    {
        return view('portal.inventario.proveedores.edit', compact('proveedor'));
    }

    public function update(ProveedorRequest $request, Proveedor $proveedor): RedirectResponse
    {
        $this->compraService->actualizarProveedor(
            $proveedor,
            $request->datosProveedor(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.inventario.proveedores.index')
            ->with('success', 'El proveedor se actualizó correctamente.');
    }

    public function cambiarEstado(CambiarEstadoCatalogoRequest $request, Proveedor $proveedor): RedirectResponse
    {
        $estado = $request->estado();

        $this->compraService->cambiarEstadoProveedor(
            $proveedor,
            $estado,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return back(fallback: route('portal.inventario.proveedores.index'))
            ->with('success', $estado === 'inactivo'
                ? 'El proveedor se desactivó: ya no se le pueden recibir compras.'
                : 'El proveedor se activó.');
    }
}
