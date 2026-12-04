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
 */

use App\Providers\AppServiceProvider;
use Tests\TestCase;

uses(TestCase::class);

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
