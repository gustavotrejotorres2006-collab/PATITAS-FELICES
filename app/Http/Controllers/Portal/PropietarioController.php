<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FiltrarPropietariosRequest;
use App\Http\Requests\Portal\PropietarioRequest;
use App\Models\Propietario;
use App\Services\PropietarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PropietarioController extends Controller
{
    public function __construct(private PropietarioService $propietarioService) {}

    /**
     * Directorio de propietarios con búsqueda por código, nombre, apellido,
     * teléfono o correo. Excluye los duplicados ya fusionados.
     */
    /**
     * Listado de propietarios sin fusionar con búsqueda, filtro de estado,
     * orden y paginación, más el contexto común de listados.
     */
    public function index(FiltrarPropietariosRequest $request): View
    {
        $filtros = $request->filtros();
        $search = $filtros['buscar'];

        $propietarios = Propietario::query()
            ->sinFusionar()
            ->withCount([
                'mascotas' => fn (Builder $query) => $query->where('mascota_propietario.estado', 'activo'),
            ])
            ->when($search !== '', fn (Builder $query) => $query->buscar($search))
            ->when($filtros['estado'], fn (Builder $query, string $estado) => $query->where('propietarios.estado', $estado))
            ->tap(fn (Builder $query) => match ($filtros['orden']) {
                'nombre_desc' => $query->orderByDesc('propietarios.nombre')->orderByDesc('propietarios.apellido'),
                'recientes' => $query->orderByDesc('propietarios.created_at'),
                'codigo' => $query->orderBy('propietarios.codigo'),
                default => $query->orderBy('propietarios.nombre')->orderBy('propietarios.apellido'),
            })
            ->orderBy('propietarios.id')
            ->paginate($filtros['por_pagina'])
            ->withQueryString();

        return view('portal.propietarios.index', [
            ...$request->contextoVista(),
            'propietarios' => $propietarios,
            'search' => $search,
            'puedeEditar' => $this->puedeEditar($request),
        ]);
    }

    public function create(): View
    {
        return view('portal.propietarios.create');
    }

    /**
     * Registra un propietario sin cuenta de usuario. Si el teléfono o el
     * correo coinciden con otro propietario y el usuario no confirmó que se
     * trata de otra persona, vuelve al formulario con las coincidencias.
     */
    public function store(PropietarioRequest $request): RedirectResponse
    {
        $datos = $request->datosPropietario();

        if (! $request->boolean('confirmar_posible_duplicado')) {
            $duplicados = $this->propietarioService->posiblesDuplicados(
                $datos['telefono'] ?? null,
                $datos['email'] ?? null,
            );

            if ($duplicados->isNotEmpty()) {
                return back()
                    ->withInput()
                    ->withErrors([
                        'posible_duplicado' => PropietarioService::MENSAJE_POSIBLE_DUPLICADO,
                    ])
                    ->with('posiblesDuplicados', $this->propietarioService->resumenDuplicados($duplicados, $datos));
            }
        }

        $propietario = $this->propietarioService->registrar(
            $datos,
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        if ($request->boolean('volver_a_cita')) {
            return redirect()
                ->route('portal.citas.create', ['propietario_id' => $propietario->id])
                ->with('success', 'Propietario '.trim($propietario->nombre.' '.$propietario->apellido).' registrado. Continúa con la cita.');
        }

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'Propietario '.trim($propietario->nombre.' '.$propietario->apellido).' registrado.');
    }

    /**
     * Ficha del propietario con sus mascotas de vínculo activo (sin datos clínicos).
     * Solo el Administrador ve la vinculación activa con una cuenta de cliente.
     * Incluye los posibles duplicados del propietario y si el usuario puede
     * fusionarlos. Un propietario ya fusionado redirige a la ficha del conservado.
     */
    public function show(Request $request, Propietario $propietario): View|RedirectResponse
    {
        if ($propietario->estaFusionado()) {
            return $this->redirigirAlConservado($propietario);
        }

        $propietario->load([
            'mascotas' => fn ($query) => $query
                ->wherePivot('estado', 'activo')
                ->orderBy('mascotas.nombre'),
        ]);
        $puedeEditar = $this->puedeEditar($request);
        $puedeVincular = $puedeEditar;
        $vinculacionActiva = $puedeVincular
            ? $propietario->vinculaciones()->activa()->with('cuenta:id,name,email,estado')->first()
            : null;

        $puedeFusionar = $this->puedeFusionar($request);
        $posiblesDuplicados = $puedeFusionar
            ? $this->propietarioService->posiblesDuplicadosDe($propietario)
            : new Collection;

        return view('portal.propietarios.show', compact(
            'propietario',
            'puedeEditar',
            'puedeVincular',
            'vinculacionActiva',
            'posiblesDuplicados',
            'puedeFusionar',
        ));
    }

    /**
     * Formulario de edición; 404 si el propietario ya fue fusionado.
     */
    public function edit(Propietario $propietario): View
    {
        abort_if($propietario->estaFusionado(), 404);

        return view('portal.propietarios.edit', compact('propietario'));
    }

    /**
     * Actualiza los datos del propietario; 404 si ya fue fusionado.
     */
    public function update(PropietarioRequest $request, Propietario $propietario): RedirectResponse
    {
        abort_if($propietario->estaFusionado(), 404);

        $this->propietarioService->update(
            $propietario,
            $request->datosPropietario(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'Datos de '.trim($propietario->nombre.' '.$propietario->apellido).' actualizados.');
    }

    /**
     * Redirige a la ficha del propietario en que se fusionó el indicado.
     */
    private function redirigirAlConservado(Propietario $propietario): RedirectResponse
    {
        $conservado = Propietario::withTrashed()->find($propietario->fusionado_en_id, ['id', 'codigo', 'nombre', 'apellido']);
        $nombre = $conservado === null
            ? 'otro propietario'
            : trim("{$conservado->codigo} · {$conservado->nombre} {$conservado->apellido}");

        return redirect()
            ->route('portal.propietarios.show', $propietario->fusionado_en_id)
            ->with('success', "Este registro se fusionó en {$nombre}.");
    }

    /**
     * Indica si el usuario autenticado puede fusionar propietarios
     * (Administrador, incluido el Superadministrador, o Recepcionista).
     */
    private function puedeFusionar(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario !== null
            && ($usuario->esAdministrador() || strtolower($usuario->role?->nombre ?? '') === 'recepcionista');
    }

    /**
     * Indica si el usuario autenticado puede editar propietarios (solo Administrador).
     */
    private function puedeEditar(Request $request): bool
    {
        return $request->user()?->esAdministrador() ?? false;
    }
}
