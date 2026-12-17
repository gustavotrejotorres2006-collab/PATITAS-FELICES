<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\BuscarTextoRequest;
use App\Http\Requests\Portal\RechazarSolicitudVinculacionRequest;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Solicitudes de vinculación enviadas por los clientes desde el portal (solo Administrador).
 */
class SolicitudVinculacionController extends Controller
{
    public function __construct(private VinculacionPropietarioService $vinculacionService) {}

    /**
     * Solicitudes pendientes, de la más antigua a la más reciente.
     */
    public function index(BuscarTextoRequest $request): View
    {
        return view('portal.vinculaciones.solicitudes', [
            'solicitudes' => $this->vinculacionService->solicitudesPendientes(termino: $request->termino()),
            'termino' => $request->termino(),
        ]);
    }

    /**
     * Confirma la solicitud revalidando todas las invariantes.
     */
    public function confirmar(Request $request, VinculacionPropietario $vinculacion): RedirectResponse
    {
        try {
            $this->vinculacionService->confirmarSolicitud(
                $vinculacion,
                $request->user(),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('portal.vinculaciones.solicitudes'));
        }

        return redirect()
            ->route('portal.vinculaciones.solicitudes')
            ->with('success', 'La solicitud se confirmó y la ficha quedó vinculada a la cuenta.');
    }

    /**
     * Rechaza la solicitud con un motivo opcional; la ficha no cambia.
     */
    public function rechazar(RechazarSolicitudVinculacionRequest $request, VinculacionPropietario $vinculacion): RedirectResponse
    {
        try {
            $this->vinculacionService->rechazarSolicitud(
                $vinculacion,
                $request->user(),
                $request->validated('motivo'),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('portal.vinculaciones.solicitudes'));
        }

        return redirect()
            ->route('portal.vinculaciones.solicitudes')
            ->with('success', 'La solicitud se rechazó. La ficha no cambió.');
    }
}
