<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Services\AltaPropietarioPortalService;
use App\Services\PortalClienteService;
use App\Services\VinculacionPropietarioService;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Inicio del portal de clientes: fichas, mascotas, próximas citas y el
 * estado de la vinculación de la cuenta.
 */
class InicioController extends Controller
{
    public function __construct(
        private PortalClienteService $portalCliente,
        private VinculacionPropietarioService $vinculacionService,
        private AltaPropietarioPortalService $altaService,
    ) {}

    /**
     * Muestra el inicio. De la ficha sugerida solo se expone si existe y su
     * nombre de pila; nunca su teléfono, dirección ni otros datos.
     */
    public function __invoke(Request $request): View
    {
        $usuario = $request->user();
        $fichas = $this->portalCliente->fichas($usuario);
        $solicitudPendiente = $this->vinculacionService->solicitudPendienteDe($usuario);
        $fichaSugerida = $this->portalCliente->fichaSugerida($usuario);

        return view('cliente.inicio', [
            'usuario' => $usuario,
            'fichas' => $fichas,
            'mascotas' => $this->portalCliente->mascotas($usuario),
            'proximasCitas' => $this->portalCliente->proximasCitas($usuario, PortalClienteService::LIMITE_PROXIMAS_INICIO),
            'solicitudPendiente' => $solicitudPendiente,
            'hayFichaSugerida' => $fichaSugerida !== null,
            'nombreFichaSugerida' => $fichaSugerida !== null ? $this->portalCliente->nombreDePila($fichaSugerida) : null,
            'puedeRegistrarFicha' => $this->altaService->motivoBloqueoAlta($usuario) === null,
            'solicitudRechazadaReciente' => $fichaSugerida === null && $this->portalCliente->solicitudRechazadaReciente($usuario),
            'correoSinVerificar' => $usuario->email_verified_at === null,
        ]);
    }
}
