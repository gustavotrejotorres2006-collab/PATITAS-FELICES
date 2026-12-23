<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(private AuthService $authService) {}

    public function create(): View
    {
        return view('auth.login');
    }

    /**
     * Inicia sesión. El correo se normaliza a minúsculas y sin espacios en
     * los extremos, igual que al registrarlo desde la gestión de usuarios.
     */
    public function store(Request $request): RedirectResponse
    {
        $email = $request->input('email');

        if (is_string($email)) {
            $request->merge(['email' => mb_strtolower(trim($email))]);
        }

        $credentials = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Ingresa tu correo electrónico.',
            'email.email' => 'Ingresa un correo electrónico válido.',
            'password.required' => 'Ingresa tu contraseña.',
        ]);

        $user = $this->authService->login($credentials, $request->boolean('recordarme'));
        $request->session()->regenerate();

        $homeRouteName = $user->portalHomeRouteName();

        if ($user->esPropietario()) {
            return $this->redireccionCliente($request);
        }

        if ($homeRouteName !== 'portal.dashboard') {
            return redirect()->route($homeRouteName);
        }

        return redirect()->intended(route('portal.dashboard'));
    }

    /**
     * Destino de una cuenta de cliente tras iniciar sesión: el enlace de
     * verificación de correo que se abrió sin sesión (para completarla sin
     * volver a pedir el correo) o, en cualquier otro caso, el inicio de
     * `mi-cuenta`. No se usa `intended()` con cualquier URL para no llevar al
     * cliente a una ruta del portal del personal.
     */
    private function redireccionCliente(Request $request): RedirectResponse
    {
        $pretendida = (string) $request->session()->pull('url.intended', '');
        $nombreRuta = $pretendida === '' ? null : rescue(
            fn (): ?string => Route::getRoutes()->match(Request::create($pretendida))->getName(),
            null,
            false,
        );

        if ($nombreRuta === 'verification.verify') {
            return redirect()->to($pretendida);
        }

        return redirect()->route('cliente.inicio');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->authService->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
