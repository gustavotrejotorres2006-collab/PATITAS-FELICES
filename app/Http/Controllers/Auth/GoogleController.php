<?php

namespace App\Http\Controllers\Auth;

use App\Exceptions\CorreoSinVerificarException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cliente\ConfirmarContrasenaRequest;
use App\Models\User;
use App\Services\AccesoGoogleService;
use App\Services\IdentidadGoogle;
use GuzzleHttp\Exception\RequestException;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Laravel\Socialite\AbstractUser as SocialiteUser;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirectResponse;
use Throwable;

/**
 * Inicio de sesión con Google para las cuentas de cliente (rol Propietario) y
 * vinculación de Google desde «Mi cuenta».
 *
 * Las dos operaciones comparten el callback porque Google solo admite las URL
 * registradas en su consola; las distingue una marca de un solo uso en la
 * sesión (`SESION_VINCULACION`). Todas las rutas responden 404 mientras
 * `AccesoGoogleService::habilitado()` sea falso.
 */
class GoogleController extends Controller
{
    /**
     * Error mostrado cuando el intercambio con Google no se completa
     * (cancelación del usuario, estado inválido o fallo de comunicación).
     */
    public const MENSAJE_ERROR_GOOGLE = 'No se pudo iniciar sesión con Google. Inténtalo de nuevo.';

    /**
     * Marca de la vinculación en curso: `{usuario_id, vence}`.
     */
    public const SESION_VINCULACION = 'google.vinculacion';

    /**
     * Identidad de Google cuyo correo ya tiene una cuenta sin verificar: `{identidad, vence}`.
     */
    public const SESION_CONFLICTO = 'google.conflicto';

    /**
     * Minutos para completar la vinculación o resolver el conflicto.
     */
    private const MINUTOS_VIGENCIA = 10;

    public const MENSAJE_ERROR_VINCULACION = 'No se pudo vincular tu cuenta de Google. Inténtalo de nuevo.';

    public const MENSAJE_CONFLICTO_VENCIDO = 'Pasó demasiado tiempo. Entra otra vez con Google.';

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
     * Inicia la vinculación de Google a la cuenta con sesión iniciada, tras
     * confirmar su contraseña. Google pide elegir cuenta para no vincular la
     * que esté abierta en el navegador sin que el cliente se dé cuenta.
     */
    public function vincular(ConfirmarContrasenaRequest $request): SymfonyRedirectResponse
    {
        $this->exigirConfiguracion();

        $request->session()->put(self::SESION_VINCULACION, [
            'usuario_id' => $request->user()->getKey(),
            'vence' => now()->addMinutes(self::MINUTOS_VIGENCIA)->getTimestamp(),
        ]);

        return $this->proveedorGoogle()
            ->scopes(['openid', 'email', 'profile'])
            ->with(['prompt' => 'select_account'])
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
     * Recibe la respuesta de Google. Sin sesión, resuelve la cuenta de cliente
     * e inicia su sesión; con sesión, solo completa una vinculación pedida
     * antes por esa misma cuenta.
     */
    public function callback(Request $request): RedirectResponse
    {
        $this->exigirConfiguracion();

        $marca = $request->session()->pull(self::SESION_VINCULACION);
        $usuario = $request->user();

        if ($usuario instanceof User && ! $this->vinculacionVigente($marca, $usuario)) {
            return redirect()->route($usuario->portalHomeRouteName());
        }

        if ($request->query->has('error')) {
            return $this->volverConError($usuario);
        }

        try {
            $googleUser = $this->proveedorGoogle()->user();
        } catch (Throwable $excepcion) {
            Log::warning('Falló el inicio de sesión con Google.', $this->contextoDelFallo($excepcion));

            return $this->volverConError($usuario);
        }

        if (! $googleUser instanceof SocialiteUser) {
            return $this->volverConError($usuario);
        }

        if ($usuario instanceof User) {
            return $this->completarVinculacion($request, $usuario, $googleUser);
        }

        try {
            $cuenta = $this->accesoGoogleService->resolverCuenta($googleUser, $request->ip(), $request->userAgent());
        } catch (CorreoSinVerificarException $excepcion) {
            $request->session()->put(self::SESION_CONFLICTO, [
                'identidad' => $excepcion->identidad->toArray(),
                'vence' => now()->addMinutes(self::MINUTOS_VIGENCIA)->getTimestamp(),
            ]);

            return redirect()->route('auth.google.conflicto');
        } catch (ValidationException $excepcion) {
            return redirect()->route('login')->withErrors($excepcion->errors());
        } catch (QueryException $excepcion) {
            Log::warning('Falló la resolución de la cuenta de Google.', ['excepcion' => $excepcion::class]);

            return $this->volverConError(null);
        }

        return $this->iniciarSesion($request, $cuenta);
    }

    /**
     * Pantalla para quien entró con Google y cuyo correo ya tiene una cuenta
     * sin verificar: demostrar que es suya o empezar una nueva.
     */
    public function conflicto(Request $request): View|RedirectResponse
    {
        $this->exigirConfiguracion();
        $identidad = $this->identidadEnConflicto($request);

        return $identidad === null
            ? $this->conflictoVencido()
            : view('auth.google-conflicto', ['correo' => $identidad->correo, 'puedeEmpezarDeNuevo' => $identidad->esAutoridad]);
    }

    /**
     * «La cuenta es mía»: asocia Google si la contraseña es correcta.
     */
    public function conflictoContrasena(Request $request): RedirectResponse
    {
        $this->exigirConfiguracion();
        $identidad = $this->identidadEnConflicto($request);

        if ($identidad === null) {
            return $this->conflictoVencido();
        }

        $datos = $request->validate(
            ['password' => ['required', 'string', 'max:255']],
            ['password.required' => 'Escribe la contraseña de tu cuenta.'],
        );

        return $this->iniciarSesion($request, $this->accesoGoogleService->asociarConContrasena(
            $identidad,
            $datos['password'],
            $request->ip(),
            $request->userAgent(),
        ))->with('success', 'Vinculamos tu cuenta de Google. Ya puedes entrar con ella o con tu contraseña.');
    }

    /**
     * «Empezar una cuenta nueva»: cierra la cuenta sin verificar y crea otra vacía.
     */
    public function conflictoNueva(Request $request): RedirectResponse
    {
        $this->exigirConfiguracion();
        $identidad = $this->identidadEnConflicto($request);

        if ($identidad === null) {
            return $this->conflictoVencido();
        }

        $request->validate(
            ['confirmo' => ['accepted']],
            ['confirmo.accepted' => 'Marca la casilla para confirmar que quieres empezar una cuenta nueva.'],
        );

        return $this->iniciarSesion($request, $this->accesoGoogleService->crearLiberandoCorreo(
            $identidad,
            $request->ip(),
            $request->userAgent(),
        ))->with('success', 'Creamos tu cuenta nueva con Google.');
    }

    private function iniciarSesion(Request $request, User $cuenta): RedirectResponse
    {
        Auth::login($cuenta);
        $request->session()->forget(self::SESION_CONFLICTO);
        $request->session()->regenerate();

        return redirect()->route($cuenta->portalHomeRouteName());
    }

    private function completarVinculacion(Request $request, User $usuario, SocialiteUser $googleUser): RedirectResponse
    {
        try {
            $this->accesoGoogleService->vincular(
                $usuario,
                $this->accesoGoogleService->identidad($googleUser),
                $request->ip(),
                $request->userAgent(),
            );
        } catch (ValidationException $excepcion) {
            return redirect()->route('cliente.acceso.show')
                ->withErrors(['google' => $excepcion->validator->errors()->first()]);
        } catch (QueryException $excepcion) {
            Log::warning('Falló la vinculación de la cuenta de Google.', ['excepcion' => $excepcion::class]);

            return $this->volverConError($usuario);
        }

        return redirect()->route('cliente.acceso.show')
            ->with('success', 'Vinculamos tu cuenta de Google. Ya puedes entrar con ella o con tu contraseña.');
    }

    /**
     * La marca debe ser de la misma cuenta y no haber vencido.
     */
    private function vinculacionVigente(mixed $marca, User $usuario): bool
    {
        return is_array($marca)
            && $marca['usuario_id'] === $usuario->getKey()
            && $marca['vence'] >= now()->getTimestamp();
    }

    private function identidadEnConflicto(Request $request): ?IdentidadGoogle
    {
        $conflicto = $request->session()->get(self::SESION_CONFLICTO);

        if (! is_array($conflicto) || $conflicto['vence'] < now()->getTimestamp()) {
            $request->session()->forget(self::SESION_CONFLICTO);

            return null;
        }

        return IdentidadGoogle::desdeArreglo($conflicto['identidad']);
    }

    private function conflictoVencido(): RedirectResponse
    {
        return redirect()->route('login')->withErrors(['email' => self::MENSAJE_CONFLICTO_VENCIDO]);
    }

    /**
     * Responde 404 si el inicio de sesión con Google no está configurado.
     */
    private function exigirConfiguracion(): void
    {
        abort_unless(AccesoGoogleService::habilitado(), 404);
    }

    /**
     * Vuelve a la pantalla desde la que se fue a Google con el error genérico.
     */
    private function volverConError(?User $usuario): RedirectResponse
    {
        return $usuario === null
            ? redirect()->route('login')->withErrors(['email' => self::MENSAJE_ERROR_GOOGLE])
            : redirect()->route('cliente.acceso.show')->withErrors(['google' => self::MENSAJE_ERROR_VINCULACION]);
    }
}
