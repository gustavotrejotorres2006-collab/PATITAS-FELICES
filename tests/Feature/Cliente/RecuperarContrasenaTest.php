<?php

/**
 * Recuperación de la contraseña por correo de las cuentas de cliente.
 *
 * Cubre: respuesta única exista o no la cuenta, solo cuentas de Propietario
 * activas reciben el enlace, el correo no viaja en la URL, restablecimiento
 * con token (verifica el correo y audita), tokens inválidos, contraseña
 * robusta y el aviso sin correo configurado.
 */

use App\Models\Auditoria;
use App\Models\User;
use App\Services\CorreoTransaccionalService;
use App\Services\RecuperacionContrasenaService;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    Notification::fake();
});

/**
 * Solicita el enlace y devuelve el token enviado a la cuenta.
 */
function recuperarContrasenaToken(User $cuenta): string
{
    test()->post(route('password.email'), ['email' => $cuenta->email]);

    $token = null;
    Notification::assertSentTo($cuenta, ResetPassword::class, function (ResetPassword $notificacion) use (&$token): bool {
        $token = $notificacion->token;

        return true;
    });

    return $token;
}

describe('solicitud del enlace', function (): void {
    it('envía el enlace a la cuenta de Propietario activa con la respuesta única', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => ' Cliente@Example.com '])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', RecuperacionContrasenaService::MENSAJE_ENLACE_SOLICITADO);

        Notification::assertSentTo($cuenta, ResetPassword::class);
    });

    it('responde igual sin enviar nada a cuentas del personal, inactivas o inexistentes', function (Closure $crearCuenta, string $correo): void {
        $crearCuenta();

        $this->from(route('password.request'))
            ->post(route('password.email'), ['email' => $correo])
            ->assertRedirect(route('password.request'))
            ->assertSessionHas('status', RecuperacionContrasenaService::MENSAJE_ENLACE_SOLICITADO);

        Notification::assertNothingSent();
    })->with([
        'personal' => [fn (): User => UserFactory::new()->administrador()->create(['email' => 'admin@example.com']), 'admin@example.com'],
        'cliente inactivo' => [fn (): User => UserFactory::new()->propietario()->inactivo()->create(['email' => 'baja@example.com']), 'baja@example.com'],
        'inexistente' => [fn (): null => null, 'nadie@example.com'],
    ]);

    it('arma el enlace solo con el token, sin el correo en la URL', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $token = recuperarContrasenaToken($cuenta);

        Notification::assertSentTo($cuenta, ResetPassword::class, function (ResetPassword $notificacion) use ($cuenta, $token): bool {
            $enlace = $notificacion->toMail($cuenta)->actionUrl;

            return $enlace === route('password.reset', ['token' => $token])
                && ! str_contains(urldecode($enlace), $cuenta->email);
        });
    });

    it('envía el enlace después de la respuesta, no durante la petición', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $diferidas = app(DeferredCallbackCollection::class);

        app(RecuperacionContrasenaService::class)->solicitarEnlace('cliente@example.com');

        expect($diferidas)->toHaveCount(1);
        Notification::assertNothingSent();

        $diferidas->invoke();

        Notification::assertSentTo($cuenta, ResetPassword::class);
    });

    it('limita las solicitudes por correo a 3 por minuto, 5 por hora y 10 por día', function (): void {
        UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $intento = 0;
        $solicitar = function () use (&$intento) {
            $intento++;

            return $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.{$intento}"])
                ->post(route('password.email'), ['email' => 'cliente@example.com']);
        };

        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();
        $solicitar()->assertTooManyRequests();

        $this->travel(61)->seconds();
        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();
        $this->travel(61)->seconds();
        $solicitar()->assertTooManyRequests();

        $this->travel(61)->minutes();
        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();
        $this->travel(61)->seconds();
        $solicitar()->assertRedirect();
        $solicitar()->assertRedirect();

        $this->travel(61)->minutes();
        $solicitar()->assertTooManyRequests();
    });

    it('limita las solicitudes por IP aunque cambie el correo', function (): void {
        foreach (range(1, 10) as $intento) {
            $this->post(route('password.email'), ['email' => "persona{$intento}@example.com"])->assertRedirect();
        }

        $this->post(route('password.email'), ['email' => 'persona11@example.com'])->assertTooManyRequests();
    });

    it('no envía enlaces si el correo no está configurado', function (): void {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]);
        UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);

        expect(CorreoTransaccionalService::disponible())->toBeFalse();

        $this->post(route('password.email'), ['email' => 'cliente@example.com'])
            ->assertSessionHasErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);

        Notification::assertNothingSent();
    });
});

describe('restablecimiento', function (): void {
    it('cambia la contraseña con el token, verifica el correo, audita y permite iniciar sesión', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create(['email' => 'cliente@example.com']);
        $token = recuperarContrasenaToken($cuenta);
        $rememberAnterior = $cuenta->remember_token;

        $this->get(route('password.reset', ['token' => $token]))
            ->assertOk()
            ->assertSee($token, false);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'Cliente@Example.com',
            'password' => 'ContrasenaNueva2026',
            'password_confirmation' => 'ContrasenaNueva2026',
        ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

        $cuenta->refresh();
        expect(Hash::check('ContrasenaNueva2026', $cuenta->password))->toBeTrue()
            ->and($cuenta->email_verified_at)->not->toBeNull()
            ->and($cuenta->remember_token)->not->toBe($rememberAnterior)
            ->and(Auditoria::query()->where('accion', 'contrasena_restablecida')->sole()->entidad_id)->toBe($cuenta->id);

        $this->post(route('login.store'), ['email' => 'cliente@example.com', 'password' => 'ContrasenaNueva2026'])
            ->assertRedirect(route('cliente.inicio'));
        $this->assertAuthenticatedAs($cuenta);
    });

    it('rechaza un token inválido o usado con el correo de otra cuenta', function (Closure $datos): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com', 'password' => 'Original12345A']);
        $otra = UserFactory::new()->propietario()->create(['email' => 'otra@example.com', 'password' => 'Original12345A']);
        $token = recuperarContrasenaToken($cuenta);

        $this->post(route('password.update'), [
            ...$datos($token),
            'password' => 'ContrasenaNueva2026',
            'password_confirmation' => 'ContrasenaNueva2026',
        ])->assertSessionHasErrors(['email' => RecuperacionContrasenaService::MENSAJE_ENLACE_INVALIDO]);

        expect(Hash::check('Original12345A', $cuenta->refresh()->password))->toBeTrue()
            ->and(Hash::check('Original12345A', $otra->refresh()->password))->toBeTrue();
    })->with([
        'token inválido' => [fn (string $token): array => ['token' => 'token-falso', 'email' => 'cliente@example.com']],
        'correo de otra cuenta' => [fn (string $token): array => ['token' => $token, 'email' => 'otra@example.com']],
        'correo inexistente' => [fn (string $token): array => ['token' => $token, 'email' => 'nadie@example.com']],
    ]);

    it('exige una contraseña robusta y confirmada', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $token = recuperarContrasenaToken($cuenta);

        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'cliente@example.com',
            'password' => 'debil',
            'password_confirmation' => 'debil',
        ])->assertSessionHasErrors('password');

        expect(Hash::check('password', $cuenta->refresh()->password))->toBeTrue();
    });
});
