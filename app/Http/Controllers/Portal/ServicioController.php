<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarServiciosRequest;
use App\Http\Requests\Portal\ServicioRequest;
use App\Models\CategoriaServicio;
use App\Models\Servicio;
use App\Services\BusquedaTexto;
use App\Services\ServicioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Catálogo de servicios (solo Administrador). Los servicios no se eliminan
 * desde el portal: se desactivan para conservar el historial de las citas.
 */
class ServicioController extends Controller
{
    /**
     * Valores admitidos del filtro `estado` del listado.
     */
    private const ESTADOS = ['todos', 'activos', 'inactivos'];

    public function __construct(private ServicioService $servicioService) {}

    /**
     * Catálogo de servicios con búsqueda por código o nombre, filtros por
     * categoría y estado, orden (nombre, precio, recientes) y paginación.
     */
    public function index(FiltrarServiciosRequest $request): View
    {
        $filtros = $request->filtros();
        $search = $filtros['buscar'];
        $categoriaId = $filtros['categoria_id'];
        $estado = $filtros['estado'] ?? 'todos';

        $servicios = Servicio::query()
            ->with('categoria:id,nombre')
            ->withCount('detallesCita')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, ['servicios.codigo', 'servicios.nombre'], $search))
            ->when($categoriaId !== null, fn (Builder $query) => $query->where('servicios.categoria_id', $categoriaId))
            ->when($estado === 'activos', fn (Builder $query) => $query->where('servicios.activo', true))
            ->when($estado === 'inactivos', fn (Builder $query) => $query->where('servicios.activo', false))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'precio_asc' => $query->orderBy('servicios.precio'),
                'precio_desc' => $query->orderByDesc('servicios.precio'),
                'recientes' => $query->orderByDesc('servicios.created_at'),
                default => $query->orderBy('servicios.nombre'),
            })
            ->orderBy('servicios.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        $categorias = CategoriaServicio::query()->withCount('servicios')->orderBy('nombre')->get(['id', 'nombre']);

        return view('portal.servicios.index', [
            ...$request->contextoVista(),
            ...compact('servicios', 'categorias', 'search', 'categoriaId', 'estado'),
        ]);
    }

    public function create(): View
    {
        return view('portal.servicios.create', [
            'categorias' => $this->categoriasSeleccionables(),
        ]);
    }

    public function store(ServicioRequest $request): RedirectResponse
    {
        $servicio = $this->servicioService->registrar(
            $request->datosServicio(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.servicios.index')
            ->with('success', 'Servicio '.$servicio->nombre.' registrado.');
    }

    public function edit(Servicio $servicio): View
    {
        return view('portal.servicios.edit', [
            'servicio' => $servicio,
            'categorias' => $this->categoriasSeleccionables($servicio->categoria_id),
        ]);
    }

    public function update(ServicioRequest $request, Servicio $servicio): RedirectResponse
    {
        $servicio = $this->servicioService->actualizar(
            $servicio,
            $request->datosServicio(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.servicios.index')
            ->with('success', 'Servicio '.$servicio->nombre.' actualizado.');
    }

    /**
     * Categorías que admite `ServicioRequest`: las activas y, en la edición,
     * la categoría actual del servicio aunque esté inactiva.
     *
     * @return Collection<int, CategoriaServicio>
     */
    private function categoriasSeleccionables(?int $categoriaActualId = null): Collection
    {
        return CategoriaServicio::query()
            ->where(fn (Builder $query) => $query
                ->where('activo', true)
                ->when($categoriaActualId !== null, fn (Builder $query) => $query->orWhereKey($categoriaActualId)))
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'activo']);
    }
}
