<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\CategoriaServicioRequest;
use App\Models\CategoriaServicio;
use App\Models\Propietario;
use App\Services\CategoriaServicioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Catálogo de categorías de servicio (solo Administrador). No se eliminan:
 * se desactivan para conservar el historial de sus servicios.
 */
class CategoriaServicioController extends Controller
{
    public function __construct(private CategoriaServicioService $categoriaServicioService) {}

    /**
     * Listado paginado con búsqueda literal por nombre y número de servicios.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['buscar'] ?? '');

        $categorias = CategoriaServicio::query()
            ->withCount('servicios')
            ->when($search !== '', fn (Builder $query) => $query->whereRaw(
                'categorias_servicio.nombre LIKE ? ESCAPE ?',
                ['%'.Propietario::escaparLike($search).'%', '\\'],
            ))
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        return view('portal.categorias-servicio.index', compact('categorias', 'search'));
    }

    public function create(): View
    {
        return view('portal.categorias-servicio.create');
    }

    public function store(CategoriaServicioRequest $request): RedirectResponse
    {
        $this->categoriaServicioService->registrar(
            $request->datosCategoria(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.categorias-servicio.index')
            ->with('success', 'La categoría se registró correctamente.');
    }

    public function edit(CategoriaServicio $categoria): View
    {
        return view('portal.categorias-servicio.edit', compact('categoria'));
    }

    public function update(CategoriaServicioRequest $request, CategoriaServicio $categoria): RedirectResponse
    {
        $this->categoriaServicioService->actualizar(
            $categoria,
            $request->datosCategoria(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.categorias-servicio.index')
            ->with('success', 'La categoría se actualizó correctamente.');
    }
}
