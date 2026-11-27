<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ServicioRequest;
use App\Models\CategoriaServicio;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Services\ServicioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
     * Listado paginado con búsqueda literal por código o nombre y filtros por
     * categoría y estado. Muestra en cuántas citas se usó cada servicio.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'categoria_id' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
        ]);
        $search = trim($filters['buscar'] ?? '');
        $categoriaId = isset($filters['categoria_id']) ? (int) $filters['categoria_id'] : null;
        $estado = $filters['estado'] ?? 'todos';

        $servicios = Servicio::query()
            ->with('categoria:id,nombre')
            ->withCount('detallesCita')
            ->when($search !== '', function (Builder $query) use ($search): void {
                $patron = '%'.Propietario::escaparLike($search).'%';

                $query->where(fn (Builder $query) => $query
                    ->whereRaw('servicios.codigo LIKE ? ESCAPE ?', [$patron, '\\'])
                    ->orWhereRaw('servicios.nombre LIKE ? ESCAPE ?', [$patron, '\\']));
            })
            ->when($categoriaId !== null, fn (Builder $query) => $query->where('categoria_id', $categoriaId))
            ->when($estado === 'activos', fn (Builder $query) => $query->where('activo', true))
            ->when($estado === 'inactivos', fn (Builder $query) => $query->where('activo', false))
            ->orderBy('nombre')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        $categorias = CategoriaServicio::query()->orderBy('nombre')->get(['id', 'nombre']);

        return view('portal.servicios.index', compact('servicios', 'categorias', 'search', 'categoriaId', 'estado'));
    }

    public function create(): View
    {
        return view('portal.servicios.create', [
            'categorias' => $this->categoriasSeleccionables(),
        ]);
    }

    public function store(ServicioRequest $request): RedirectResponse
    {
        $this->servicioService->registrar(
            $request->datosServicio(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.servicios.index')
            ->with('success', 'El servicio se registró correctamente.');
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
        $this->servicioService->actualizar(
            $servicio,
            $request->datosServicio(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.servicios.index')
            ->with('success', 'El servicio se actualizó correctamente.');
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
