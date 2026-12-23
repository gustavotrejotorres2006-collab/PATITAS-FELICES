<?php

/**
 * Endurecimiento HTTP para producción (despliegue en Hostinger).
 *
 * - `SecurityHeaders` agrega las cabeceras de seguridad a las respuestas
 *   `web` y HSTS solo cuando la petición es HTTPS.
 * - `trustProxies(at: '*')` hace que una petición reenviada por la CDN con
 *   `X-Forwarded-Proto: https` se reconozca como segura.
 * - `AppServiceProvider` fuerza `https` en las URL generadas solo en
 *   producción.
 * - La `Content-Security-Policy` solo ejecuta scripts en línea que llevan el
 *   nonce de la petición y no se envía con el servidor de desarrollo de Vite.
 */

use App\Models\User;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    // Un public/hot olvidado en la copia local no debe cambiar el resultado.
    Vite::useHotFile(storage_path('framework/testing/vite-hot-inexistente'));
});

it('adds the security headers to web responses', function () {
    $response = $this->get(route('login'));

    $response->assertOk()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
});

it('does not send HSTS over plain HTTP', function () {
    $response = $this->get('http://localhost/login');

    $response->assertOk()->assertHeaderMissing('Strict-Transport-Security');
});

it('sends HSTS without includeSubDomains over HTTPS', function () {
    $response = $this->get('https://localhost/login');

    $response->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('treats a request forwarded by the proxy as HTTPS', function () {
    $response = $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
        ->withHeader('X-Forwarded-Proto', 'https')
        ->get('http://localhost/login');

    $response->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
});

it('generates https URLs in production', function () {
    $this->app->detectEnvironment(fn (): string => 'production');
    (new AppServiceProvider($this->app))->boot();

    expect(route('login'))->toStartWith('https://')->toEndWith('/login');
});

it('keeps the request scheme outside production', function () {
    $this->get('http://localhost/login');

    expect(route('login'))->toBe('http://localhost/login');
});

it('sends a Content-Security-Policy whose nonce matches the inline scripts', function () {
    $response = $this->actingAs(User::factory()->administrador()->create())
        ->get(route('portal.dashboard'));

    $response->assertOk();
    $politica = $response->headers->get('Content-Security-Policy');

    expect($politica)
        ->toContain("default-src 'self'")
        ->toContain("object-src 'none'")
        ->toContain("frame-ancestors 'self'")
        ->toMatch("/script-src 'self' 'nonce-[A-Za-z0-9]+'/");

    preg_match("/'nonce-([A-Za-z0-9]+)'/", $politica, $coincidencia);
    preg_match_all('/<script(?: nonce="([^"]*)")?>/', $response->getContent(), $scripts);

    expect($scripts[0])->not->toBeEmpty()
        ->and(array_unique($scripts[1]))->toBe([$coincidencia[1]]);
});

it('uses a different nonce on each request', function () {
    $primera = $this->get(route('login'))->headers->get('Content-Security-Policy');
    $segunda = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($primera)->not->toBe($segunda);
});

it('omits the Content-Security-Policy while the Vite dev server is running', function () {
    $archivoHot = tempnam(sys_get_temp_dir(), 'vite-hot');
    file_put_contents($archivoHot, 'http://localhost:5173');
    Vite::useHotFile($archivoHot);

    try {
        $this->get(route('login'))->assertOk()->assertHeaderMissing('Content-Security-Policy');
    } finally {
        unlink($archivoHot);
    }
});

it('allows form submissions to redirect to the Mercado Pago checkout and Google', function () {
    $politica = $this->get(route('login'))->headers->get('Content-Security-Policy');

    expect($politica)->toContain("form-action 'self' https://*.mercadopago.com.mx https://*.mercadopago.com https://*.mercadolibre.com https://accounts.google.com;");
});
