<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\BloqueoAgendaRequest;
use App\Models\BloqueoAgenda;
use App\Models\Profesional;
use App\Services\BloqueoAgendaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Administración de los bloqueos de agenda (solo Administrador): bloqueos de
 * un profesional y cierres de toda la clínica. Registrar o editar un bloqueo
 * no cancela citas ni cirugías: la edición muestra las que quedan afectadas.
 */
class BloqueoAgendaController extends Controller
{
    /**
     * Valores admitidos del filtro `vigencia` del listado.
     */
    private const VIGENCIAS = ['vigentes', 'todos'];

    /**
     * Valor del filtro `profesional` que selecciona los cierres de clínica.
     */
    private const FILTRO_CLINICA = 'clinica';

    public function __construct(private BloqueoAgendaService $bloqueoAgendaService) {}

    /**
     * Listado paginado, filtrable por profesional (o cierres de clínica) y
     * por vigencia (por defecto, los que aún no terminan).
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'profesional' => ['nullable', 'string', 'regex:/^(clinica|[1-9]\d{0,9})$/'],
            'vigencia' => ['nullable', Rule::in(self::VIGENCIAS)],
        ]);
        $profesionalFiltro = $filters['profesional'] ?? null;
        $vigencia = $filters['vigencia'] ?? 'vigentes';

        $bloqueos = BloqueoAgenda::query()
            ->with(['profesional:id,nombre,apellido', 'creador:id,name'])
            ->when($profesionalFiltro === self::FILTRO_CLINICA, fn (Builder $query) => $query->whereNull('profesional_id'))
            ->when(
                $profesionalFiltro !== null && $profesionalFiltro !== self::FILTRO_CLINICA,
                fn (Builder $query) => $query->where('profesional_id', (int) $profesionalFiltro),
            )
            ->when($vigencia === 'vigentes', fn (Builder $query) => $query->where('fin', '>', now()))
            ->orderBy('inicio', $vigencia === 'vigentes' ? 'asc' : 'desc')
            ->orderBy('id')
            ->paginate(15)
            ->withQueryString();

        return view('portal.bloqueos-agenda.index', [
            'bloqueos' => $bloqueos,
            'profesionales' => $this->profesionales(),
            'profesionalFiltro' => $profesionalFiltro,
            'vigencia' => $vigencia,
        ]);
    }

    public function create(): View
    {
        return view('portal.bloqueos-agenda.create', [
            'profesionales' => $this->profesionales(),
        ]);
    }

    public function store(BloqueoAgendaRequest $request): RedirectResponse
    {
        $bloqueo = $this->bloqueoAgendaService->registrar(
            $request->datosBloqueo(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.bloqueos-agenda.edit', $bloqueo)
            ->with('success', 'Bloqueo registrado '.$this->periodo($bloqueo).'. Revisa las citas y cirugías afectadas.');
    }

    /**
     * Formulario de edición con las citas y cirugías que el bloqueo afecta.
     */
    public function edit(BloqueoAgenda $bloqueo): View
    {
        return view('portal.bloqueos-agenda.edit', [
            'bloqueo' => $bloqueo->load('profesional:id,nombre,apellido'),
            'profesionales' => $this->profesionales(),
            'afectaciones' => $this->bloqueoAgendaService->afectaciones($bloqueo),
        ]);
    }

    public function update(BloqueoAgendaRequest $request, BloqueoAgenda $bloqueo): RedirectResponse
    {
        $bloqueo = $this->bloqueoAgendaService->actualizar(
            $bloqueo,
            $request->datosBloqueo(),
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.bloqueos-agenda.edit', $bloqueo)
            ->with('success', 'Bloqueo actualizado '.$this->periodo($bloqueo).'. Revisa las citas y cirugías afectadas.');
    }

    /**
     * Elimina el bloqueo y libera ese horario de la agenda.
     */
    public function destroy(Request $request, BloqueoAgenda $bloqueo): RedirectResponse
    {
        $this->bloqueoAgendaService->eliminar(
            $bloqueo,
            (int) $request->user()->getKey(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.bloqueos-agenda.index')
            ->with('success', 'Bloqueo eliminado '.$this->periodo($bloqueo).'; ese horario vuelve a estar disponible en la agenda.');
    }

    /**
     * Profesionales seleccionables en el formulario y en el filtro. Incluye
     * a los inactivos: bloquear su agenda no tiene efectos adversos y permite
     * conservar los bloqueos ya registrados.
     *
     * @return Collection<int, Profesional>
     */
    private function profesionales(): Collection
    {
        return Profesional::query()
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->get(['id', 'nombre', 'apellido', 'estado']);
    }

    /**
     * Periodo del bloqueo para los avisos.
     */
    private function periodo(BloqueoAgenda $bloqueo): string
    {
        return 'del '.$bloqueo->inicio->format('d/m/Y H:i').' al '.$bloqueo->fin->format('d/m/Y H:i');
    }
}
