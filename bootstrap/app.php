<?php

use App\Http\Middleware\Authenticate;
use App\Http\Middleware\PermissionMiddleware;
use App\Http\Middleware\RedirectIfAuthenticated;
use App\Http\Middleware\RoleMiddleware;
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

        $middleware->alias([
            'auth' => Authenticate::class,
            'guest' => RedirectIfAuthenticated::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
