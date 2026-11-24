<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\PropietarioRequest;
use App\Models\Propietario;
use App\Services\PropietarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PropietarioController extends Controller
{
    public function __construct(private PropietarioService $propietarioService) {}

    /**
     * Directorio de propietarios con búsqueda por código, nombre, apellido,
     * teléfono o correo.
     */
    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['buscar'] ?? '');

        $propietarios = Propietario::query()
            ->withCount([
                'mascotas' => fn (Builder $query) => $query->where('mascota_propietario.estado', 'activo'),
            ])
            ->when($search !== '', fn (Builder $query) => $query->buscar($search))
            ->orderBy('nombre')
            ->orderBy('apellido')
            ->paginate(15)
            ->withQueryString();
        $puedeEditar = $this->puedeEditar($request);

        return view('portal.propietarios.index', compact('propietarios', 'search', 'puedeEditar'));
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
                        'posible_duplicado' => 'Ya existe un propietario registrado con el mismo teléfono o correo. Revisa las coincidencias: selecciona el existente o confirma que se trata de otra persona.',
                    ])
                    ->with('posiblesDuplicados', $this->resumenDuplicados($duplicados, $datos));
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
                ->with('success', 'El propietario se registró correctamente. Continúa con la cita.');
        }

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'El propietario se registró correctamente.');
    }

    /**
     * Ficha del propietario con sus mascotas de vínculo activo (sin datos clínicos).
     */
    public function show(Request $request, Propietario $propietario): View
    {
        $propietario->load([
            'mascotas' => fn ($query) => $query
                ->wherePivot('estado', 'activo')
                ->orderBy('mascotas.nombre'),
        ]);
        $puedeEditar = $this->puedeEditar($request);

        return view('portal.propietarios.show', compact('propietario', 'puedeEditar'));
    }

    public function edit(Propietario $propietario): View
    {
        return view('portal.propietarios.edit', compact('propietario'));
    }

    public function update(PropietarioRequest $request, Propietario $propietario): RedirectResponse
    {
        $this->propietarioService->update($propietario, $request->datosPropietario());

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'Los datos del propietario se actualizaron correctamente.');
    }

    /**
     * Indica si el usuario autenticado puede editar propietarios (solo Administrador).
     */
    private function puedeEditar(Request $request): bool
    {
        return strtolower($request->user()?->role?->nombre ?? '') === 'administrador';
    }

    /**
     * Convierte las coincidencias en un arreglo serializable para la sesión,
     * indicando por qué dato coincide cada una.
     *
     * @param  Collection<int, Propietario>  $duplicados
     * @param  array<string, mixed>  $datos
     * @return list<array{id: int, codigo: string, nombre_completo: string, telefono: ?string, email: ?string, estado: string, coincide_por: list<'telefono'|'correo'>}>
     */
    private function resumenDuplicados(Collection $duplicados, array $datos): array
    {
        $digitos = $this->propietarioService->soloDigitos($datos['telefono'] ?? null);
        $correo = Str::lower(trim((string) ($datos['email'] ?? '')));

        return $duplicados->map(function (Propietario $duplicado) use ($digitos, $correo): array {
            $coincidePor = [];

            if ($digitos !== '' && $this->propietarioService->soloDigitos($duplicado->telefono) === $digitos) {
                $coincidePor[] = 'telefono';
            }

            if ($correo !== '' && Str::lower((string) $duplicado->email) === $correo) {
                $coincidePor[] = 'correo';
            }

            return [
                'id' => $duplicado->id,
                'codigo' => $duplicado->codigo,
                'nombre_completo' => trim($duplicado->nombre.' '.$duplicado->apellido),
                'telefono' => $duplicado->telefono,
                'email' => $duplicado->email,
                'estado' => $duplicado->estado,
                'coincide_por' => $coincidePor,
            ];
        })->values()->all();
    }
}
