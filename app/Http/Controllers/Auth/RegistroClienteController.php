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
 * Si el envío de correos no está configurado, la vista muestra el aviso de
 * `CorreoTransaccionalService` y el envío del formulario se rechaza.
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
     * Crea la cuenta, inicia su sesión y lleva a la pantalla de verificación.
     */
    public function store(RegistroClienteRequest $request): RedirectResponse
    {
        if (! CorreoTransaccionalService::disponible()) {
            return back()->withInput($request->safe()->only(['name', 'email']))
                ->withErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);
        }

        $resultado = $this->registroClienteService->registrar(
            $request->datosCuenta(),
            $request->ip(),
            $request->userAgent(),
        );

        Auth::login($resultado['cuenta']);
        $request->session()->regenerate();

        $redireccion = redirect()->route('verification.notice');

        return $resultado['correo_enviado']
            ? $redireccion->with('status', 'Cuenta de '.$resultado['cuenta']->name.' creada. Te enviamos un enlace para verificar tu correo.')
            : $redireccion->withErrors(['email' => RegistroClienteService::MENSAJE_ENVIO_FALLIDO]);
    }
}
