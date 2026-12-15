<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RecuperarContrasenaRequest;
use App\Http\Requests\Auth\RestablecerContrasenaRequest;
use App\Services\CorreoTransaccionalService;
use App\Services\RecuperacionContrasenaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

/**
 * Recuperación de la contraseña por correo de las cuentas de cliente:
 * solicitud del enlace (`password.request`, `password.email`) y formulario
 * del enlace (`password.reset`, `password.update`). El nombre
 * `password.reset` lo usa la notificación de Laravel para armar el enlace.
 */
class RecuperarContrasenaController extends Controller
{
    public function __construct(private RecuperacionContrasenaService $recuperacionContrasenaService) {}

    public function create(): View
    {
        return view('auth.recuperar-contrasena', [
            'correoDisponible' => CorreoTransaccionalService::disponible(),
        ]);
    }

    /**
     * Responde siempre con el mismo mensaje, exista o no la cuenta; el envío
     * ocurre después de la respuesta.
     */
    public function store(RecuperarContrasenaRequest $request): RedirectResponse
    {
        if (! CorreoTransaccionalService::disponible()) {
            return back()->withInput()->withErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);
        }

        $this->recuperacionContrasenaService->solicitarEnlace($request->validated('email'));

        return back()->with('status', RecuperacionContrasenaService::MENSAJE_ENLACE_SOLICITADO);
    }

    /**
     * Formulario del enlace. El correo no viene en la URL: lo escribe el cliente.
     */
    public function edit(string $token): View
    {
        return view('auth.restablecer-contrasena', ['token' => $token]);
    }

    public function update(RestablecerContrasenaRequest $request): RedirectResponse
    {
        $this->recuperacionContrasenaService->restablecer(
            $request->datosRestablecimiento(),
            $request->ip(),
            $request->userAgent(),
        );

        return redirect()->route('login')
            ->with('status', 'Tu contraseña se actualizó. Ya puedes iniciar sesión.');
    }
}
