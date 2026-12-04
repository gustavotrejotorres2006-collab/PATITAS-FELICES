<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Agrega cabeceras de seguridad HTTP a todas las respuestas del grupo `web`.
 *
 * - `X-Content-Type-Options: nosniff`: impide que el navegador adivine el tipo
 *   de contenido de una respuesta.
 * - `X-Frame-Options: SAMEORIGIN`: evita que otro sitio incruste el portal en
 *   un iframe (clickjacking).
 * - `Referrer-Policy`: no envía la ruta completa del portal a sitios externos.
 * - `Permissions-Policy`: desactiva cámara, micrófono y geolocalización, que la
 *   aplicación no usa.
 * - `Strict-Transport-Security`: solo en peticiones HTTPS (los navegadores la
 *   ignoran por HTTP). No incluye `includeSubDomains` porque el dominio padre
 *   aloja sitios de otras personas y esta política no debe afectarlos.
 *
 * No define `Content-Security-Policy`: requiere revisar antes los scripts y
 * estilos en línea de las vistas.
 */
class SecurityHeaders
{
    /**
     * Duración de HSTS: un año, en segundos.
     */
    private const HSTS_MAX_AGE = 31536000;

    /**
     * Agrega las cabeceras de seguridad a la respuesta.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.self::HSTS_MAX_AGE);
        }

        return $response;
    }
}
