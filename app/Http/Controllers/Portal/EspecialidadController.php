<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarEspecialidadesRequest;
use App\Models\Especialidad;
use App\Services\BusquedaTexto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class EspecialidadController extends Controller
{
    /**
     * Catálogo de especialidades con búsqueda por nombre o descripción,
     * filtro de estado, orden y paginación.
     */
    public function index(FiltrarEspecialidadesRequest $request): View
    {
        $filtros = $request->filtros();
        $search = $filtros['buscar'];

        $especialidades = Especialidad::query()
            ->withCount('profesionales')
            ->tap(fn (Builder $query) => BusquedaTexto::aplicar($query, ['especialidades.nombre', 'especialidades.descripcion'], $search))
            ->when($filtros['estado'] === 'activos', fn (Builder $query) => $query->where('especialidades.activo', true))
            ->when($filtros['estado'] === 'inactivos', fn (Builder $query) => $query->where('especialidades.activo', false))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'profesionales' => $query->orderByDesc('profesionales_count'),
                default => $query->orderBy('especialidades.nombre'),
            })
            ->orderBy('especialidades.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        return view('portal.especialidades.index', [
            ...$request->contextoVista(),
            'especialidades' => $especialidades,
            'search' => $search,
        ]);
    }

    public function create(): View
    {
        return view('portal.especialidades.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $especialidad = Especialidad::query()->create($this->validatedSpecialtyData($request));

        return redirect()
            ->route('portal.especialidades.index')
            ->with('success', 'Especialidad '.$especialidad->nombre.' registrada.');
    }

    public function edit(Especialidad $especialidad): View
    {
        return view('portal.especialidades.edit', compact('especialidad'));
    }

    public function update(Request $request, Especialidad $especialidad): RedirectResponse
    {
        $especialidad->update($this->validatedSpecialtyData($request, $especialidad));

        return redirect()
            ->route('portal.especialidades.index')
            ->with('success', 'Especialidad '.$especialidad->nombre.' actualizada.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSpecialtyData(Request $request, ?Especialidad $especialidad = null): array
    {
        return $request->validate([
            'nombre' => [
                'required',
                'string',
                'max:255',
                Rule::unique('especialidades', 'nombre')->ignore($especialidad),
            ],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean'],
        ], [
            'nombre.required' => 'El nombre de la especialidad es obligatorio.',
            'nombre.unique' => 'Ya existe una especialidad con ese nombre.',
        ]) + ['activo' => $request->boolean('activo', $especialidad?->activo ?? true)];
    }
}
