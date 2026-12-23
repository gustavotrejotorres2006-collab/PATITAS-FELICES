<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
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
 * - `Content-Security-Policy`: solo permite recursos del propio sitio. Los
 *   scripts en línea necesitan el nonce de la petición
 *   (`nonce="{{ Vite::cspNonce() }}"`), así que un script inyectado no se
 *   ejecuta. Los estilos en línea sí se permiten (atributos `style` y la
 *   página de error 500 autónoma). No se envía mientras corre el servidor de
 *   desarrollo de Vite, que sirve los recursos desde otro origen.
 *   `form-action` admite además Mercado Pago: los navegadores aplican esa
 *   directiva a las redirecciones que siguen al envío de un formulario, y
 *   «Pagar» responde con una redirección al Checkout Pro. También admite la
 *   página de Google, a la que redirige «Vincular Google» en Mi cuenta.
 */
class SecurityHeaders
{
    /**
     * Duración de HSTS: un año, en segundos.
     */
    private const HSTS_MAX_AGE = 31536000;

    /**
     * Destinos de pago a los que puede redirigir el envío de un formulario
     * (Checkout Pro y sus pasos de autenticación).
     */
    private const DESTINOS_DE_PAGO = 'https://*.mercadopago.com.mx https://*.mercadopago.com https://*.mercadolibre.com';

    /**
     * Pantalla de consentimiento de Google (`cliente.acceso.google.vincular`).
     */
    private const DESTINO_GOOGLE = 'https://accounts.google.com';

    /**
     * Agrega las cabeceras de seguridad a la respuesta.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');

        if (! Vite::isRunningHot()) {
            $response->headers->set('Content-Security-Policy', $this->contentSecurityPolicy(Vite::cspNonce()));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age='.self::HSTS_MAX_AGE);
        }

        return $response;
    }

    /**
     * Política de contenido para el nonce de la petición actual.
     */
    private function contentSecurityPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            "script-src 'self' 'nonce-{$nonce}'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data:",
            "font-src 'self'",
            "connect-src 'self'",
            "object-src 'none'",
            "base-uri 'self'",
            "form-action 'self' ".self::DESTINOS_DE_PAGO.' '.self::DESTINO_GOOGLE,
            "frame-ancestors 'self'",
        ]);
    }
}
