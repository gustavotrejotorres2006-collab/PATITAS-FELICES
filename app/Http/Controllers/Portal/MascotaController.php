<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\MascotaRequest;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Services\MascotaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class MascotaController extends Controller
{
    public function __construct(private MascotaService $mascotaService) {}

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $search = trim($filters['buscar'] ?? '');

        $mascotas = Mascota::query()
            ->sinFusionar()
            ->with([
                'propietarios' => fn (BelongsToMany $query) => $query->wherePivot('estado', 'activo'),
            ])
            ->when($search !== '', function (Builder $query) use ($search): void {
                $patron = '%'.Propietario::escaparLike($search).'%';

                $query->where(function (Builder $query) use ($patron): void {
                    foreach (['codigo', 'nombre', 'especie'] as $columna) {
                        $query->orWhereRaw("mascotas.{$columna} LIKE ? ESCAPE ?", [$patron, '\\']);
                    }

                    $query->orWhereHas('propietarios', function (Builder $query) use ($patron): void {
                        $query->where('mascota_propietario.estado', 'activo')
                            ->where(function (Builder $query) use ($patron): void {
                                $query->whereRaw('propietarios.nombre LIKE ? ESCAPE ?', [$patron, '\\'])
                                    ->orWhereRaw('propietarios.apellido LIKE ? ESCAPE ?', [$patron, '\\']);
                            });
                    });
                });
            })
            ->orderBy('nombre')
            ->paginate(15)
            ->withQueryString();

        $puedeEditar = $this->puedeEditar($request);

        return view('portal.mascotas.index', compact('mascotas', 'search', 'puedeEditar'));
    }

    /**
     * Ficha de la mascota con su cartilla (vacunaciones y alergias activas,
     * `Mascota::cargarCartilla()`); no muestra atenciones ni notas clínicas.
     * El detalle clínico de la cartilla (reacción y observaciones de alergias,
     * lote de vacunas) solo se muestra con `$verDetalleClinico`. Una mascota
     * ya fusionada redirige a la ficha de la conservada.
     */
    public function show(Request $request, Mascota $mascota): View|RedirectResponse
    {
        if ($mascota->estaFusionada()) {
            $conservada = Mascota::withTrashed()->find($mascota->fusionado_en_id, ['id', 'codigo', 'nombre']);
            $nombre = $conservada === null ? 'otra mascota' : "{$conservada->codigo} · {$conservada->nombre}";

            return redirect()
                ->route('portal.mascotas.show', $mascota->fusionado_en_id)
                ->with('success', "Este registro se fusionó en {$nombre}.");
        }

        $mascota->load([
            'propietarios' => fn (BelongsToMany $query) => $query->wherePivot('estado', 'activo'),
            'validador:id,name',
        ]);
        $mascota->cargarCartilla();
        $puedeEditar = $this->puedeEditar($request);
        $verDetalleClinico = $this->verDetalleClinico($request);
        $puedeValidar = $this->puedeValidar($request);

        return view('portal.mascotas.show', compact('mascota', 'puedeEditar', 'verDetalleClinico', 'puedeValidar'));
    }

    /**
     * Formulario de edición; 404 si la mascota ya fue fusionada.
     */
    public function edit(Mascota $mascota): View
    {
        abort_if($mascota->estaFusionada(), 404);

        return view('portal.mascotas.edit', compact('mascota'));
    }

    /**
     * Actualiza los datos de la mascota; 404 si ya fue fusionada.
     */
    public function update(MascotaRequest $request, Mascota $mascota): RedirectResponse
    {
        abort_if($mascota->estaFusionada(), 404);

        $this->mascotaService->update(
            $mascota,
            $request->datosMascota(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.mascotas.show', $mascota)
            ->with('success', 'Los datos de la mascota se actualizaron correctamente.');
    }

    /**
     * Marca como validada una mascota registrada por el cliente desde su
     * portal (Administrador y Recepcionista); 404 si ya fue fusionada. Las
     * mascotas registradas por la clínica no requieren validación.
     */
    public function validar(Request $request, Mascota $mascota): RedirectResponse
    {
        abort_if($mascota->estaFusionada(), 404);

        $validada = $this->mascotaService->validar(
            $mascota,
            $request->user(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('portal.mascotas.show', $mascota)
            ->with('success', match (true) {
                $validada => 'La mascota quedó validada.',
                $mascota->origen !== Mascota::ORIGEN_PORTAL => 'La mascota la registró la clínica; no requiere validación.',
                default => 'La mascota ya estaba validada.',
            });
    }

    public function create(Propietario $propietario): View
    {
        abort_if($propietario->estado !== 'activo', 404);

        return view('portal.mascotas.create', compact('propietario'));
    }

    /**
     * Registra una mascota y la vincula como principal con el propietario.
     * Con `volver_a_cita` continúa en el formulario de nueva cita.
     */
    public function store(MascotaRequest $request, Propietario $propietario): RedirectResponse
    {
        abort_if($propietario->estado !== 'activo', 404);

        $this->mascotaService->registrarParaPropietario(
            $propietario,
            $request->datosMascota(),
            $request->user()->id,
            $request->ip(),
            $request->userAgent(),
        );

        if ($request->boolean('volver_a_cita')) {
            return redirect()
                ->route('portal.citas.create', ['propietario_id' => $propietario->id])
                ->with('success', 'La mascota se registró y quedó asociada al propietario. Continúa con la cita.');
        }

        return redirect()
            ->route('portal.propietarios.show', $propietario)
            ->with('success', 'La mascota se registró y quedó asociada al propietario.');
    }

    /**
     * Indica si el usuario autenticado puede editar mascotas (solo Administrador).
     */
    private function puedeEditar(Request $request): bool
    {
        return $request->user()?->esAdministrador() ?? false;
    }

    /**
     * Indica si el usuario autenticado puede validar mascotas registradas sin
     * validar: Administrador y Recepcionista (los roles de la ruta
     * `portal.mascotas.validar`).
     */
    private function puedeValidar(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario !== null
            && ($usuario->esAdministrador() || strtolower($usuario->role?->nombre ?? '') === 'recepcionista');
    }

    /**
     * Indica si el usuario autenticado puede ver el detalle clínico de la
     * cartilla: Administrador y Veterinario (sin distinguir mayúsculas, como
     * `User::esAdministrador()`); no la Recepcionista.
     */
    private function verDetalleClinico(Request $request): bool
    {
        $usuario = $request->user();

        return $usuario !== null
            && ($usuario->esAdministrador() || strtolower($usuario->role?->nombre ?? '') === 'veterinario');
    }
}
