<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FusionarPropietarioRequest;
use App\Models\Propietario;
use App\Services\FusionPropietarioService;
use App\Services\PropietarioService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fusión de propietarios duplicados (Administrador y Recepcionista): elegir el
 * duplicado, revisar la vista previa y confirmar la fusión irreversible.
 */
class FusionPropietarioController extends Controller
{
    public function __construct(
        private FusionPropietarioService $fusionService,
        private PropietarioService $propietarioService,
    ) {}

    /**
     * Pantalla para elegir el duplicado: sugerencias por teléfono o correo y
     * búsqueda manual (`?buscar=`).
     */
    public function create(Request $request, Propietario $propietario): View
    {
        abort_if($propietario->estaFusionado(), 404);

        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
        ]);
        $busqueda = trim($filtros['buscar'] ?? '');

        $sugerencias = $this->propietarioService->posiblesDuplicadosDe($propietario);
        $resultados = $busqueda !== ''
            ? $this->fusionService->buscarCandidatos($propietario, $busqueda)
            : new Collection;

        return view('portal.propietarios.fusion.create', compact('propietario', 'sugerencias', 'busqueda', 'resultados'));
    }

    /**
     * Vista previa de la fusión de `$duplicado` en `$propietario` (el que se
     * conserva): datos de ambos, conteos, efecto sobre la cuenta, bloqueos y huella.
     */
    public function preview(Request $request, Propietario $propietario, Propietario $duplicado): View
    {
        $resumen = $this->fusionService->vistaPrevia($propietario, $duplicado, $request->user());
        $conservado = $this->conMascotasActivas($propietario);
        $duplicado = $this->conMascotasActivas($duplicado);
        $puedeFusionar = $resumen['bloqueos'] === [];

        return view('portal.propietarios.fusion.preview', compact('conservado', 'duplicado', 'resumen', 'puedeFusionar'));
    }

    /**
     * Ejecuta la fusión. Si una regla de negocio la impide, regresa a la vista
     * previa con el mensaje.
     */
    public function store(FusionarPropietarioRequest $request, Propietario $propietario, Propietario $duplicado): RedirectResponse
    {
        try {
            $conservado = $this->fusionService->fusionar(
                $propietario,
                $duplicado,
                $request->user(),
                $request->validated('huella'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('portal.propietarios.fusion.preview', [$propietario, $duplicado]));
        }

        return redirect()
            ->route('portal.propietarios.show', $conservado)
            ->with('success', "Propietario {$duplicado->nombre} {$duplicado->apellido} ({$duplicado->codigo}) fusionado en {$conservado->nombre} {$conservado->apellido} ({$conservado->codigo}).");
    }

    /**
     * Recarga el propietario con el número de mascotas con vínculo activo.
     */
    private function conMascotasActivas(Propietario $propietario): Propietario
    {
        return $propietario->loadCount([
            'mascotas' => fn (Builder $query) => $query->where('mascota_propietario.estado', 'activo'),
        ]);
    }
}
