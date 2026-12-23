<?php

/**
 * Registro propio de cuentas de cliente con correo y contraseña y
 * verificación del correo (`MustVerifyEmail`).
 *
 * Cubre: formulario, registro sin correo saliente, alta con el correo sin
 * verificar, rechazo genérico de correos registrados, contraseña robusta,
 * limitador, verificación con enlace firmado, reenvío del enlace y el
 * bloqueo de `mi-cuenta` hasta verificar.
 */

use App\Models\Auditoria;
use App\Models\User;
use App\Services\CorreoTransaccionalService;
use App\Services\RegistroClienteService;
use Database\Factories\UserFactory;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    Notification::fake();
});

/**
 * Datos válidos del formulario de registro.
 *
 * @return array<string, string>
 */
function registroClienteDatos(array $cambios = []): array
{
    return [
        'name' => 'Laura',
        'apellidos' => 'Méndez',
        'email' => 'laura@example.com',
        'telefono' => '55 1234 5678',
        'password' => 'PatitasSeguras2026',
        'password_confirmation' => 'PatitasSeguras2026',
        'acepta_privacidad' => '1',
        ...$cambios,
    ];
}

/**
 * Simula un servidor sin el buzón SMTP configurado.
 */
function registroClienteSinCorreo(): void
{
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.hostinger.com',
        'mail.mailers.smtp.username' => null,
        'mail.mailers.smtp.password' => null,
    ]);
}

/**
 * Enlace firmado de verificación de la cuenta, como el del correo.
 */
function registroClienteEnlaceVerificacion(User $cuenta, ?string $correo = null): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes(60), [
        'id' => $cuenta->getKey(),
        'hash' => sha1($correo ?? $cuenta->getEmailForVerification()),
    ]);
}

describe('formulario de registro', function (): void {
    it('muestra el formulario con el aviso de privacidad y los enlaces de acceso', function (): void {
        $this->get(route('registro'))
            ->assertOk()
            ->assertSee('action="'.route('registro.store').'"', false)
            ->assertSee(route('legal.privacidad'), false)
            ->assertSee(route('login'), false);
    });

    it('enlaza el registro y la recuperación de contraseña desde el inicio de sesión', function (): void {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('registro'), false)
            ->assertSee(route('password.request'), false);
    });

    it('redirige a la cuenta con sesión iniciada', function (): void {
        $this->actingAs(UserFactory::new()->propietario()->create())
            ->get(route('registro'))
            ->assertRedirect(route('cliente.inicio'));
    });
});

describe('alta de la cuenta', function (): void {
    it('crea la cuenta de Propietario sin verificar, inicia sesión, envía la verificación y audita', function (): void {
        $this->post(route('registro.store'), registroClienteDatos(['email' => '  Laura@Example.COM ']))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('verification.notice'));

        $cuenta = User::query()->where('email', 'laura@example.com')->sole();

        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta->esPropietario())->toBeTrue()
            ->and($cuenta->estado)->toBe('activo')
            ->and($cuenta->email_verified_at)->toBeNull()
            ->and($cuenta->google_id)->toBeNull()
            ->and($cuenta->name)->toBe('Laura Méndez')
            ->and($cuenta->telefono)->toBe('55 1234 5678');

        Notification::assertSentTo($cuenta, VerifyEmail::class);

        expect(Auditoria::query()->where('accion', 'cuenta_cliente_registrada')->sole())
            ->entidad_id->toBe($cuenta->id)
            ->datos_nuevos->toMatchArray(['origen' => 'correo', 'estado' => 'activo']);
    });

    it('rechaza con un mensaje genérico un correo ya registrado', function (Closure $crearCuenta, string $correo): void {
        $crearCuenta();
        $cuentasAntes = User::query()->count();

        $this->post(route('registro.store'), registroClienteDatos(['email' => $correo]))
            ->assertSessionHasErrors(['email' => RegistroClienteService::MENSAJE_CORREO_REGISTRADO]);

        $this->assertGuest();
        expect(User::query()->count())->toBe($cuentasAntes);
        Notification::assertNothingSent();
    })->with([
        'cuenta del personal guardada con mayúsculas' => [
            fn (): User => UserFactory::new()->administrador()->create(['email' => 'Laura@Example.com']),
            'laura@example.com',
        ],
        'cuenta creada con Google' => [
            fn (): User => UserFactory::new()->propietario()->conGoogle()->create(['email' => 'laura@gmail.com']),
            'LAURA@gmail.com',
        ],
    ]);

    it('exige una contraseña robusta, confirmada y la aceptación del aviso de privacidad', function (array $cambios, string $campo): void {
        $this->post(route('registro.store'), registroClienteDatos($cambios))
            ->assertSessionHasErrors($campo);

        expect(User::query()->where('email', 'laura@example.com')->exists())->toBeFalse();
    })->with([
        'menos de 12 caracteres' => [['password' => 'Corta12', 'password_confirmation' => 'Corta12'], 'password'],
        'sin mayúsculas' => [['password' => 'patitasseguras2026', 'password_confirmation' => 'patitasseguras2026'], 'password'],
        'sin números' => [['password' => 'PatitasSegurasYa', 'password_confirmation' => 'PatitasSegurasYa'], 'password'],
        'confirmación distinta' => [['password_confirmation' => 'OtraContrasena2026'], 'password'],
        'sin aceptar el aviso' => [['acepta_privacidad' => null], 'acepta_privacidad'],
        'sin teléfono' => [['telefono' => ''], 'telefono'],
        'teléfono con letras' => [['telefono' => 'llámame'], 'telefono'],
        'correo inválido' => [['email' => 'no-es-correo'], 'email'],
    ]);

    it('crea la cuenta y entra a mi-cuenta sin verificar si no hay correo saliente', function (): void {
        registroClienteSinCorreo();

        $this->post(route('registro.store'), registroClienteDatos())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $cuenta = User::query()->where('email', 'laura@example.com')->sole();
        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta->email_verified_at)->toBeNull();
        Notification::assertNothingSent();

        $this->get(route('cliente.inicio'))->assertOk();
        $this->get(route('verification.notice'))->assertRedirect(route('cliente.inicio'));
    });

    it('vuelve a exigir la verificación cuando el correo saliente está disponible', function (): void {
        registroClienteSinCorreo();
        $this->post(route('registro.store'), registroClienteDatos());
        config(['mail.default' => 'array']);

        $this->get(route('cliente.inicio'))->assertRedirect(route('verification.notice'));
    });

    it('limita los registros a 3 por minuto y 10 por hora por IP', function (): void {
        $registrar = function (int $numero) {
            $respuesta = $this->post(route('registro.store'), registroClienteDatos(['email' => "cliente{$numero}@example.com"]));
            auth()->logout();

            return $respuesta;
        };

        foreach (range(1, 3) as $numero) {
            $registrar($numero)->assertRedirect(route('verification.notice'));
        }

        $registrar(4)->assertTooManyRequests();

        foreach (range(5, 11) as $numero) {
            $this->travel(61)->seconds();
            $registrar($numero)->assertRedirect(route('verification.notice'));
        }

        $this->travel(61)->seconds();
        $registrar(12)->assertTooManyRequests();

        expect(User::query()->where('email', 'like', 'cliente%@example.com')->count())->toBe(10);
    });
});

describe('verificación del correo', function (): void {
    it('envía a la verificación a la cuenta sin verificar que entra a mi-cuenta', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->get(route('cliente.citas.create'))
            ->assertRedirect(route('verification.notice'));

        $this->actingAs($cuenta)
            ->get(route('verification.notice'))
            ->assertOk()
            ->assertSee($cuenta->email)
            ->assertSee(route('verification.send'), false);
    });

    it('verifica el correo con el enlace firmado y lleva a mi-cuenta', function (): void {
        $this->freezeSecond();
        $cuenta = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->get(registroClienteEnlaceVerificacion($cuenta))
            ->assertRedirect(route('cliente.inicio'));

        expect($cuenta->refresh()->email_verified_at?->equalTo(now()))->toBeTrue();

        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk();
    });

    it('rechaza un enlace alterado, sin firma o de otra cuenta', function (Closure $enlace): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create();
        $otra = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->get($enlace($cuenta, $otra))
            ->assertForbidden();

        expect($cuenta->refresh()->email_verified_at)->toBeNull()
            ->and($otra->refresh()->email_verified_at)->toBeNull();
    })->with([
        'hash de otro correo' => [fn (User $cuenta): string => registroClienteEnlaceVerificacion($cuenta, 'otro@example.com')],
        'sin firma' => [fn (User $cuenta): string => route('verification.verify', ['id' => $cuenta->id, 'hash' => sha1($cuenta->email)])],
        'enlace de otra cuenta' => [fn (User $cuenta, User $otra): string => registroClienteEnlaceVerificacion($otra)],
    ]);

    it('completa la verificación tras iniciar sesión si el enlace se abrió sin sesión', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create(['password' => 'PatitasSeguras2026']);
        $enlace = registroClienteEnlaceVerificacion($cuenta);

        $this->get($enlace)->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'PatitasSeguras2026'])
            ->assertRedirect($enlace);

        $this->get($enlace)->assertRedirect(route('cliente.inicio'));
        expect($cuenta->refresh()->email_verified_at)->not->toBeNull();
    });

    it('reenvía el enlace de verificación', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->from(route('verification.notice'))
            ->post(route('verification.send'))
            ->assertRedirect(route('verification.notice'))
            ->assertSessionHas('status');

        Notification::assertSentTo($cuenta, VerifyEmail::class);
    });

    it('limita el reenvío a 1 por minuto y 5 por hora por cuenta', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create();
        $reenviar = fn () => $this->actingAs($cuenta)->from(route('verification.notice'))->post(route('verification.send'));

        $reenviar()->assertRedirect(route('verification.notice'));
        $reenviar()->assertTooManyRequests();

        foreach (range(2, 5) as $intento) {
            $this->travel(61)->seconds();
            $reenviar()->assertRedirect(route('verification.notice'));
        }

        $this->travel(61)->seconds();
        $reenviar()->assertTooManyRequests();

        Notification::assertSentToTimes($cuenta, VerifyEmail::class, 5);
    });

    it('limita el reenvío a 20 por hora desde una misma IP aunque cambie la cuenta', function (): void {
        $cuentas = UserFactory::new()->propietario()->unverified()->count(21)->create();

        foreach ($cuentas->take(20) as $cuenta) {
            $this->actingAs($cuenta)->post(route('verification.send'))->assertRedirect();
        }

        $this->actingAs($cuentas->last())->post(route('verification.send'))->assertTooManyRequests();
        Notification::assertNotSentTo($cuentas->last(), VerifyEmail::class);
    });

    it('no reenvía el enlace si el correo no está configurado', function (): void {
        registroClienteSinCorreo();
        $cuenta = UserFactory::new()->propietario()->unverified()->create();

        $this->actingAs($cuenta)
            ->from(route('verification.notice'))
            ->post(route('verification.send'))
            ->assertSessionHasErrors(['email' => CorreoTransaccionalService::MENSAJE_NO_DISPONIBLE]);

        Notification::assertNothingSent();
    });

    it('no envía la verificación a una cuenta ya verificada', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->actingAs($cuenta)
            ->post(route('verification.send'))
            ->assertRedirect(route('cliente.inicio'));

        $this->actingAs($cuenta)
            ->get(route('verification.notice'))
            ->assertRedirect(route('cliente.inicio'));

        Notification::assertNothingSent();
    });
});

it('propone nombre y apellidos por separado en la ficha de propietario', function (): void {
    registroClienteSinCorreo();

    $this->post(route('registro.store'), registroClienteDatos(['name' => 'Ana María', 'apellidos' => 'López Ruiz']));

    expect(User::query()->where('email', 'laura@example.com')->firstOrFail()->name)->toBe('Ana María López Ruiz');

    $this->get(route('cliente.alta.create'))
        ->assertOk()
        ->assertViewHas('nombre', 'Ana María')
        ->assertViewHas('apellidos', 'López Ruiz');
});
