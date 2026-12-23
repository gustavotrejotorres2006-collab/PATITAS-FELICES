<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegistroClienteRequest;
use App\Services\CorreoTransaccionalService;
use App\Services\RegistroClienteService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Registro propio de cuentas de cliente (rol Propietario) con correo y contraseña.
 *
 * Funciona también sin correo saliente: la cuenta entra directamente a «Mi
 * cuenta» con el correo sin verificar (ver `VerificarCorreoSiEsPosible`).
 */
class RegistroClienteController extends Controller
{
    public function __construct(private RegistroClienteService $registroClienteService) {}

    public function create(): View
    {
        return view('auth.registro', [
            'correoDisponible' => CorreoTransaccionalService::disponible(),
        ]);
    }

    /**
     * Crea la cuenta e inicia su sesión. Lleva a la pantalla de verificación
     * o, si la clínica no puede enviar correos, a «Mi cuenta».
     */
    public function store(RegistroClienteRequest $request): RedirectResponse
    {
        $resultado = $this->registroClienteService->registrar(
            $request->datosCuenta(),
            $request->ip(),
            $request->userAgent(),
        );

        Auth::login($resultado['cuenta']);
        $request->session()->regenerate();

        if (! CorreoTransaccionalService::disponible()) {
            return redirect()->route('cliente.inicio')->with('success', 'Tu cuenta está lista.');
        }

        $redireccion = redirect()->route('verification.notice');

        return $resultado['correo_enviado']
            ? $redireccion->with('status', 'Cuenta de '.$resultado['cuenta']->name.' creada. Te enviamos un enlace para verificar tu correo.')
            : $redireccion->withErrors(['email' => RegistroClienteService::MENSAJE_ENVIO_FALLIDO]);
    }
}
