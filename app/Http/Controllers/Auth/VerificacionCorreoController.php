<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\CorreoTransaccionalService;
use App\Services\RegistroClienteService;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Verificación del correo de las cuentas de cliente (`MustVerifyEmail`).
 *
 * `verification.notice` es el destino de `VerificarCorreoSiEsPosible` en
 * `mi-cuenta` (sin correo saliente no se exige y regresa al inicio);
 * `verification.verify` es el enlace firmado del correo y `verification.send`
 * reenvía el enlace.
 */
class VerificacionCorreoController extends Controller
{
    public function __construct(private RegistroClienteService $registroClienteService) {}

    public function aviso(Request $request): View|RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        if ($usuario->hasVerifiedEmail() || ! CorreoTransaccionalService::disponible()) {
            return redirect()->route($usuario->portalHomeRouteName());
        }

        return view('auth.verificar-correo', ['correo' => $usuario->email]);
    }

    /**
     * Marca el correo como verificado. `EmailVerificationRequest` comprueba que
     * el enlace firmado corresponda a la cuenta con sesión iniciada.
     */
    public function verificar(EmailVerificationRequest $request): RedirectResponse
    {
        $request->fulfill();

        /** @var User $usuario */
        $usuario = $request->user();

        return redirect()->route($usuario->portalHomeRouteName())
            ->with('status', 'Tu correo quedó verificado.');
    }

    public function reenviar(Request $request): RedirectResponse
    {
        /** @var User $usuario */
        $usuario = $request->user();

        if ($usuario->hasVerifiedEmail()) {
            return redirect()->route($usuario->portalHomeRouteName());
        }

        if (! CorreoTransaccionalService::disponible()) {
            return back()->withErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);
        }

        if (! $this->registroClienteService->enviarVerificacion($usuario)) {
            return back()->withErrors(['email' => 'No pudimos enviar el correo de verificación. Inténtalo de nuevo en unos minutos.']);
        }

        return back()->with('status', 'Te enviamos un nuevo enlace de verificación.');
    }
}
