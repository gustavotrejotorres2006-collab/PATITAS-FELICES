<?php

namespace App\Http\Controllers\Cliente;

use App\Http\Controllers\Auth\GoogleController;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\ConfirmarContrasenaRequest;
use App\Http\Requests\Cliente\CrearContrasenaRequest;
use App\Services\AccesoGoogleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Formas de entrar a la cuenta de cliente: correo y contraseña, y Google.
 */
class AccesoController extends Controller
{
    public function __construct(private AccesoGoogleService $accesoGoogleService) {}

    public function show(Request $request): View
    {
        return view('cliente.acceso', [
            'usuario' => $request->user(),
            'conGoogle' => AccesoGoogleService::habilitado(),
        ]);
    }

    /**
     * Primera contraseña de una cuenta creada con Google.
     */
    public function crearContrasena(CrearContrasenaRequest $request): RedirectResponse
    {
        $this->accesoGoogleService->crearContrasena($request->user(), $request->validated('password'), $request->ip(), $request->userAgent());
        $request->session()->regenerate();

        return redirect()->route('cliente.acceso.show')
            ->with('success', 'Contraseña creada. Ya puedes entrar con tu correo o con Google.');
    }

    /**
     * Quita la cuenta de Google. La contraseña confirmada demuestra que al
     * cliente le queda otra forma de entrar; además cierra las sesiones de
     * otros dispositivos, que pudieron abrirse con Google.
     */
    public function desvincular(ConfirmarContrasenaRequest $request): RedirectResponse
    {
        $this->accesoGoogleService->desvincular($request->user(), $request->ip(), $request->userAgent());
        $request->user()->refresh();
        Auth::logoutOtherDevices($request->validated('password'));
        $request->session()->forget(GoogleController::SESION_VINCULACION);

        return redirect()->route('cliente.acceso.show')
            ->with('success', 'Desvinculamos tu cuenta de Google. Desde ahora entras con tu correo y contraseña.');
    }
}
