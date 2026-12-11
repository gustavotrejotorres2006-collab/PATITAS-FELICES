<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Controller;
use App\Services\PortalClienteService;
use App\Services\VinculacionPropietarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Solicitud de vinculación del cliente con la ficha que la clínica tiene a su correo.
 */
class VinculacionController extends Controller
{
    public function __construct(
        private PortalClienteService $portalCliente,
        private VinculacionPropietarioService $vinculacionService,
    ) {}

    /**
     * Mensaje cuando la cuenta no tiene el correo verificado.
     */
    public const MENSAJE_CORREO_SIN_VERIFICAR = 'Tu correo no está verificado; comunícate con la clínica.';

    /**
     * Solicita vincular la ficha sugerida. El id de la ficha no viene del
     * formulario: se recalcula en el servidor con la ficha sugerida. Sin
     * ficha sugerida se explica el motivo cuando es el correo sin verificar o
     * un rechazo reciente.
     */
    public function store(Request $request): RedirectResponse
    {
        $usuario = $request->user();
        $ficha = $this->portalCliente->fichaSugerida($usuario);

        if ($ficha === null) {
            $mensaje = match (true) {
                $usuario->email_verified_at === null => self::MENSAJE_CORREO_SIN_VERIFICAR,
                $this->portalCliente->solicitudRechazadaReciente($usuario) => VinculacionPropietarioService::MENSAJE_SOLICITUD_RECHAZADA_RECIENTE,
                default => 'No encontramos una ficha de la clínica que puedas solicitar. Comunícate con la clínica.',
            };

            throw ValidationException::withMessages([
                'vinculacion' => $mensaje,
            ])->redirectTo(route('cliente.inicio'));
        }

        try {
            $this->vinculacionService->solicitar($usuario, $ficha, $request->ip(), $request->userAgent());
        } catch (ValidationException $exception) {
            throw $exception->redirectTo(route('cliente.inicio'));
        }

        return redirect()
            ->route('cliente.inicio')
            ->with('success', 'Enviamos tu solicitud de vinculación. La clínica la revisará y te avisará cuando esté lista.');
    }
}
