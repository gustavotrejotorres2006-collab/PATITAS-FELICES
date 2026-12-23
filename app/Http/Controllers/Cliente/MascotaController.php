<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\StoreMascotaRequest;
use App\Models\Mascota;
use App\Services\AltaPropietarioPortalService;
use App\Services\MascotaService;
use App\Services\PortalClienteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Mascotas del cliente: listado, cartilla y alta sobre sus fichas vinculadas.
 */
class MascotaController extends Controller
{
    public function __construct(
        private PortalClienteService $portalCliente,
        private AltaPropietarioPortalService $altaService,
    ) {}

    /**
     * Mascotas activas de las fichas propias.
     */
    public function index(Request $request): View
    {
        $usuario = $request->user();

        return view('cliente.mascotas.index', [
            'mascotas' => $this->portalCliente->mascotas($usuario),
            'fichas' => $this->portalCliente->fichas($usuario),
        ]);
    }

    /**
     * Cartilla de una mascota propia (404 si no es de la cuenta).
     */
    public function show(Request $request, int $mascota): View
    {
        return view('cliente.mascotas.show', $this->portalCliente->cartilla($request->user(), $mascota));
    }

    /**
     * Formulario de alta. Sin fichas vinculadas no hay dónde registrarla y se
     * vuelve al inicio, donde el cliente puede registrar o vincular su ficha.
     */
    public function create(Request $request, MascotaService $mascotaService): View|RedirectResponse
    {
        $fichas = $this->portalCliente->fichas($request->user());

        if ($fichas->isEmpty()) {
            return redirect()
                ->route('cliente.inicio')
                ->withErrors(['propietario_id' => 'Para registrar una mascota primero necesitas una ficha de propietario vinculada.']);
        }

        return view('cliente.mascotas.create', [
            'fichas' => $fichas,
            'especies' => Mascota::ESPECIES,
            'sexos' => Mascota::SEXOS,
            'especiesCatalogo' => $mascotaService->especiesCatalogo(),
        ]);
    }

    /**
     * Registra la mascota en una ficha propia; queda pendiente de validar por el personal.
     */
    public function store(StoreMascotaRequest $request): RedirectResponse
    {
        $usuario = $request->user();
        $ficha = $this->portalCliente->ficha($usuario, (int) $request->validated('propietario_id'));

        if ($ficha === null) {
            throw ValidationException::withMessages([
                'propietario_id' => AltaPropietarioPortalService::MENSAJE_FICHA_AJENA,
            ]);
        }

        $mascota = $this->altaService->registrarMascota(
            $usuario,
            $ficha,
            $request->datosMascota(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()
            ->route('cliente.mascotas.show', $mascota->id)
            ->with('success', 'Mascota '.$mascota->nombre.' registrada. El personal confirmará sus datos en tu próxima visita.');
    }
}
