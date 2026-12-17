<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AccesoGoogleService;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\AbstractUser as SocialiteUser;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Inicio de sesión con Google para las cuentas de cliente (rol Propietario).
 *
 * Ambas rutas responden 404 mientras `AccesoGoogleService::habilitado()` sea falso.
 */
class GoogleController extends Controller
{
    /**
     * Error mostrado cuando el intercambio con Google no se completa
     * (cancelación del usuario, estado inválido o fallo de comunicación).
     */
    public const MENSAJE_ERROR_GOOGLE = 'No se pudo iniciar sesión con Google. Inténtalo de nuevo.';

    public function __construct(private AccesoGoogleService $accesoGoogleService) {}

    /**
     * Redirige a la pantalla de consentimiento de Google con PKCE: Socialite
     * guarda el `code_verifier` en la sesión y lo envía al canjear el código.
     */
    public function redirect(): SymfonyRedirectResponse
    {
        $this->exigirConfiguracion();

        return $this->proveedorGoogle()
            ->scopes(['openid', 'email', 'profile'])
            ->redirect();
    }

    /**
     * Proveedor de Google con PKCE activado. Debe usarse tanto al redirigir como
     * al recibir la respuesta: si el callback no activa PKCE, Socialite no envía
     * el `code_verifier` guardado en la sesión y Google rechaza el canje del
     * código con `invalid_grant`.
     */
    private function proveedorGoogle(): Provider
    {
        /** @var GoogleProvider $proveedor En pruebas es un `FakeProvider` que reenvía las llamadas. */
        $proveedor = Socialite::driver('google');

        return $proveedor->enablePKCE();
    }

    /**
     * Datos seguros para el registro de un fallo con Google: la clase de la
     * excepción y, si Google respondió con un error HTTP, su estado y los campos
     * `error` y `error_description` (nunca el código, el token ni el secreto).
     *
     * @return array{excepcion: class-string, estado?: int, error?: string, descripcion?: string}
     */
    private function contextoDelFallo(Throwable $excepcion): array
    {
        $contexto = ['excepcion' => $excepcion::class];

        if ($excepcion instanceof RequestException && $excepcion->getResponse() !== null) {
            $respuesta = $excepcion->getResponse();
            $cuerpo = json_decode((string) $respuesta->getBody(), true);
            $contexto['estado'] = $respuesta->getStatusCode();

            if (is_array($cuerpo)) {
                $contexto['error'] = mb_substr((string) ($cuerpo['error'] ?? ''), 0, 100);
                $contexto['descripcion'] = mb_substr((string) ($cuerpo['error_description'] ?? ''), 0, 200);
            }
        }

        return $contexto;
    }

    /**
     * Recibe la respuesta de Google, resuelve la cuenta de cliente e inicia su sesión.
     */
    public function callback(Request $request): RedirectResponse
    {
        $this->exigirConfiguracion();

        if ($request->query->has('error')) {
            return $this->volverAlLogin(self::MENSAJE_ERROR_GOOGLE);
        }

        try {
            $googleUser = $this->proveedorGoogle()->user();
        } catch (Throwable $excepcion) {
            Log::warning('Falló el inicio de sesión con Google.', $this->contextoDelFallo($excepcion));

            return $this->volverAlLogin(self::MENSAJE_ERROR_GOOGLE);
        }

        if (! $googleUser instanceof SocialiteUser) {
            return $this->volverAlLogin(self::MENSAJE_ERROR_GOOGLE);
        }

        try {
            $cuenta = $this->accesoGoogleService->resolverCuenta($googleUser, $request->ip(), $request->userAgent());
        } catch (ValidationException $excepcion) {
            return redirect()->route('login')->withErrors($excepcion->errors());
        } catch (QueryException $excepcion) {
            Log::warning('Falló la resolución de la cuenta de Google.', ['excepcion' => $excepcion::class]);

            return $this->volverAlLogin(self::MENSAJE_ERROR_GOOGLE);
        }

        Auth::login($cuenta);
        $request->session()->regenerate();

        return redirect()->route($cuenta->portalHomeRouteName());
    }

    /**
     * Responde 404 si el inicio de sesión con Google no está configurado.
     */
    private function exigirConfiguracion(): void
    {
        abort_unless(AccesoGoogleService::habilitado(), 404);
    }

    private function volverAlLogin(string $mensaje): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => $mensaje]);
    }
}
