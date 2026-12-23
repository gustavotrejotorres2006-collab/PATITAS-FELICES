<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CambiarEstadoCatalogoRequest;
use App\Http\Requests\Portal\FiltrarProveedoresRequest;
use App\Http\Requests\Portal\ProveedorRequest;
use App\Models\Proveedor;
use App\Services\BusquedaTexto;
use App\Services\CompraService;
use Illuminate\Database\Eloquent\Builder;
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

    /**
     * Listado de proveedores con búsqueda por nombre, teléfono o correo,
     * filtro de estado, orden y paginación.
     */
    public function index(FiltrarProveedoresRequest $request): View
    {
        $filtros = $request->filtros();

        $proveedores = Proveedor::query()
            ->withCount('compras')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, [
                'proveedores.nombre',
                'proveedores.telefono',
                'proveedores.email',
            ], $filtros['buscar']))
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->where('proveedores.estado', $estado))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'nombre_desc' => $query->orderByDesc('proveedores.nombre'),
                'recientes' => $query->orderByDesc('proveedores.created_at'),
                default => $query->orderBy('proveedores.nombre'),
            })
            ->orderBy('proveedores.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        return view('portal.inventario.proveedores.index', [
            ...$request->contextoVista(),
            'proveedores' => $proveedores,
        ]);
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
            ->with('success', 'Proveedor '.$proveedor->nombre.' actualizado.');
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
                ? 'Proveedor '.$proveedor->nombre.' desactivado: ya no se le pueden recibir compras.'
                : 'Proveedor '.$proveedor->nombre.' activado.');
    }
}
