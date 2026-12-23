<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CategoriaServicioRequest;
use App\Http\Requests\Portal\FiltrarCategoriasServicioRequest;
use App\Models\CategoriaServicio;
use App\Services\BusquedaTexto;
use App\Services\CategoriaServicioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Catálogo de categorías de servicio (solo Administrador). No se eliminan:
 * se desactivan para conservar el historial de sus servicios.
 */
class CategoriaServicioController extends Controller
{
    public function __construct(private CategoriaServicioService $categoriaServicioService) {}

    /**
     * Catálogo de categorías de servicio con búsqueda por nombre, orden y
     * paginación.
     */
    public function index(FiltrarCategoriasServicioRequest $request): View
    {
        $filtros = $request->filtros();
        $search = $filtros['buscar'];

        $categorias = CategoriaServicio::query()
            ->withCount('servicios')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, ['categorias_servicio.nombre'], $search))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'servicios' => $query->orderByDesc('servicios_count'),
                default => $query->orderBy('categorias_servicio.nombre'),
            })
            ->orderBy('categorias_servicio.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        return view('portal.categorias-servicio.index', [
            ...$request->contextoVista(),
            'categorias' => $categorias,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('portal.categorias-servicio.create');
    }

    public function store(CategoriaServicioRequest $request): RedirectResponse
    {
        $categoria = $this->categoriaServicioService->registrar(
            $request->datosCategoria(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.categorias-servicio.index')
            ->with('success', 'Categoría '.$categoria->nombre.' registrada.');
    }

    public function edit(CategoriaServicio $categoria): View
    {
        return view('portal.categorias-servicio.edit', compact('categoria'));
    }

    public function update(CategoriaServicioRequest $request, CategoriaServicio $categoria): RedirectResponse
    {
        $categoria = $this->categoriaServicioService->actualizar(
            $categoria,
            $request->datosCategoria(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.categorias-servicio.index')
            ->with('success', 'Categoría '.$categoria->nombre.' actualizada.');
    }
}
