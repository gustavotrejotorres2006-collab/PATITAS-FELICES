<?php

namespace App\Http\Middleware;

use App\Services\CorreoTransaccionalService;
use Closure;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sustituye a `verified` en `mi-cuenta`: exige el correo verificado solo si la
 * clínica puede enviar el enlace. Sin correo saliente la cuenta sin verificar
 * entra, pero no puede solicitar fichas de la clínica (lo impiden
 * `PortalClienteService` y `VinculacionPropietarioService`).
 */
class VerificarCorreoSiEsPosible
{
    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof MustVerifyEmail
            && ! $usuario->hasVerifiedEmail()
            && CorreoTransaccionalService::disponible()) {
            abort_if($request->expectsJson(), 403, 'Tu correo no está verificado.');

            return redirect()->route('verification.notice');
        }

        return $next($request);
    }
}
