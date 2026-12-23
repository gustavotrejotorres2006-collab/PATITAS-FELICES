<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\FusionarMascotaRequest;
use App\Models\Mascota;
use App\Services\FusionMascotaService;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Fusión de mascotas duplicadas (Administrador y Recepcionista): elegir la
 * duplicada, revisar la vista previa (solo conteos, sin contenido clínico) y
 * confirmar la fusión irreversible.
 */
class FusionMascotaController extends Controller
{
    public function __construct(private FusionMascotaService $fusionService) {}

    /**
     * Pantalla para elegir la mascota duplicada entre las demás mascotas
     * activas de sus propietarios con vínculo activo.
     */
    public function create(Mascota $mascota): View
    {
        abort_if($mascota->estaFusionada(), 404);

        $candidatas = $this->fusionService->candidatas($mascota);

        return view('portal.mascotas.fusion.create', compact('mascota', 'candidatas'));
    }

    /**
     * Vista previa de la fusión de `$duplicado` en `$mascota` (la que se
     * conserva). Se pasa el usuario autenticado para que los bloqueos por rol
     * (cuenta de cliente vinculada) se muestren antes de confirmar.
     */
    public function preview(Request $request, Mascota $mascota, Mascota $duplicado): View
    {
        $resumen = $this->fusionService->vistaPrevia($mascota, $duplicado, $request->user());
        $conservada = $this->conPropietariosActivos($mascota);
        $duplicada = $this->conPropietariosActivos($duplicado);
        $puedeFusionar = $resumen['bloqueos'] === [];

        return view('portal.mascotas.fusion.preview', compact('conservada', 'duplicada', 'resumen', 'puedeFusionar'));
    }

    /**
     * Ejecuta la fusión. Si una regla de negocio la impide, regresa a la vista
     * previa con el mensaje.
     */
    public function store(FusionarMascotaRequest $request, Mascota $mascota, Mascota $duplicado): RedirectResponse
    {
        try {
            $conservada = $this->fusionService->fusionar(
                $mascota,
                $duplicado,
                $request->user(),
                $request->validated('huella'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('portal.mascotas.fusion.preview', [$mascota, $duplicado]));
        }

        return redirect()
            ->route('portal.mascotas.show', $conservada)
            ->with('success', "Mascota {$duplicado->nombre} ({$duplicado->codigo}) fusionada en {$conservada->nombre} ({$conservada->codigo}).");
    }

    /**
     * Carga los propietarios con vínculo activo de la mascota (solo datos de contacto básicos).
     */
    private function conPropietariosActivos(Mascota $mascota): Mascota
    {
        return $mascota->load([
            'propietarios' => fn (BelongsToMany $query) => $query
                ->wherePivot('estado', 'activo')
                ->select(['propietarios.id', 'propietarios.codigo', 'propietarios.nombre', 'propietarios.apellido']),
        ]);
    }
}
