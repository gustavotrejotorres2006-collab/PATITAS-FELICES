<?php

/**
 * En producción, los transportes `log` y `array` no envían correos reales:
 * `CorreoTransaccionalService::disponible()` debe tratarlos como «correo no
 * configurado» y desactivar el registro con correo, el reenvío de la
 * verificación y la recuperación de contraseña, con el aviso
 * `MENSAJE_NO_DISPONIBLE`, para que ningún cliente quede sin verificar por un
 * correo que solo se escribió en el log.
 */

use App\Models\User;
use App\Services\CorreoTransaccionalService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    Notification::fake();
    Http::preventStrayRequests();
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $this->app['env'] = 'production';
    config(['mail.from.address' => 'contacto@clinicaveterinaria.uptex.com.mx']);

    /*
     * Fuera de `testing`, Laravel ya no omite la verificación CSRF en las
     * pruebas: cada POST envía el token de la sesión, como un formulario real.
     */
    $this->withSession(['_token' => 'token-csrf-de-prueba']);
});

/**
 * Datos del POST con el token CSRF de la sesión.
 *
 * @param  array<string, string>  $datos
 * @return array<string, string>
 */
function correoProduccionConToken(array $datos = []): array
{
    return ['_token' => 'token-csrf-de-prueba', ...$datos];
}

dataset('transportes sin envío real', ['log', 'array']);

it('considera el correo no configurado en producción', function (string $transporte): void {
    config(['mail.default' => $transporte]);

    expect(app()->isProduction())->toBeTrue()
        ->and(CorreoTransaccionalService::disponible())->toBeFalse();
})->with('transportes sin envío real');

it('sigue considerando configurado el transporte en local', function (string $transporte): void {
    $this->app['env'] = 'local';
    config(['mail.default' => $transporte]);

    expect(CorreoTransaccionalService::disponible())->toBeTrue();
})->with('transportes sin envío real');

it('desactiva el registro con correo con el aviso', function (string $transporte): void {
    config(['mail.default' => $transporte]);

    $this->get(route('registro'))
        ->assertOk()
        ->assertSee(CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE);

    $this->post(route('registro.store'), correoProduccionConToken([
        'name' => 'Laura Méndez',
        'email' => 'laura@example.com',
        'password' => 'PatitasSeguras2026',
        'password_confirmation' => 'PatitasSeguras2026',
        'acepta_privacidad' => '1',
    ]))->assertSessionHasErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);

    $this->assertGuest();
    expect(User::query()->where('email', 'laura@example.com')->exists())->toBeFalse();
    Notification::assertNothingSent();
})->with('transportes sin envío real');

it('desactiva el reenvío de la verificación con el aviso', function (string $transporte): void {
    config(['mail.default' => $transporte]);
    $cuenta = UserFactory::new()->propietario()->unverified()->create();

    $this->actingAs($cuenta)
        ->from(route('verification.notice'))
        ->post(route('verification.send'), correoProduccionConToken())
        ->assertSessionHasErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);

    Notification::assertNothingSent();
})->with('transportes sin envío real');

it('desactiva la recuperación de contraseña con el aviso', function (string $transporte): void {
    config(['mail.default' => $transporte]);
    UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee(CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE);

    $this->post(route('password.email'), correoProduccionConToken(['email' => 'cliente@example.com']))
        ->assertSessionHasErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);

    Notification::assertNothingSent();
})->with('transportes sin envío real');
