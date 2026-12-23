<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RoleMiddleware;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\VerificarCorreoSiEsPosible;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        /*
         * `AuthenticateSession` (alias `auth.session`) en el grupo `web`: guarda
         * en la sesión el hash de la contraseña y cierra la sesión cuando ya no
         * coincide, de modo que cambiar la contraseña invalida las sesiones de
         * otros dispositivos con cualquier driver de sesión. Se aplica al grupo
         * completo (no ruta por ruta) para cubrir todas las rutas autenticadas,
         * incluidas las futuras; con invitados no hace nada.
         */
        $middleware->authenticateSessions();
        $middleware->redirectGuestsTo(fn (): string => route('login'));
        $middleware->preventRequestForgery(except: ['webhooks/mercado-pago']);

        /*
         * Producción en hosting compartido detrás de la CDN de Hostinger: las
         * IP de los proxies no son fijas, así que se confía en cualquiera para
         * leer `X-Forwarded-*` (esquema HTTPS e IP real del visitante, que usan
         * los limitadores de peticiones). `trustHosts()` limita las respuestas
         * al host de `APP_URL` y sus subdominios fuera de `local` y de las
         * pruebas, lo que protege los enlaces absolutos (p. ej. el
         * restablecimiento de contraseña) frente a cabeceras `Host` falsas.
         */
        $middleware->trustProxies(at: '*');
        $middleware->trustHosts();

        $middleware->web(append: [
            SecurityHeaders::class,
        ]);

        $middleware->alias([
            'auth' => Authenticate::class,
            'guest' => RedirectIfAuthenticated::class,
            'role' => RoleMiddleware::class,
            'correo.verificado' => VerificarCorreoSiEsPosible::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
