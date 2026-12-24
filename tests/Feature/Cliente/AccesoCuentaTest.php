<?php

/**
 * Cuentas de cliente con correo sin verificar y sus formas de entrar.
 *
 * - Conflicto al entrar con Google: el correo ya tiene una cuenta sin
 *   verificar (posible registro previo con un correo ajeno).
 * - Vincular y desvincular Google desde «Mi cuenta».
 * - Aislamiento de la cuenta sin verificar cuando no hay correo saliente:
 *   no ve ni descubre fichas de la clínica.
 * - «Recordarme» solo en cuentas de cliente.
 */

use App\Http\Controllers\Auth\GoogleController;
use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\AccesoGoogleService;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Vite;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const ACCESO_CONTRASENA = 'PatitasSeguras2026';

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

    config()->set('services.google', [
        'client_id' => 'client-id-de-prueba',
        'client_secret' => 'client-secret-de-prueba',
        'redirect' => 'http://localhost/auth/google/callback',
    ]);
    config(['mail.default' => 'smtp', 'mail.mailers.smtp.username' => null, 'mail.mailers.smtp.password' => null]);
});

/**
 * Google devolverá esta cuenta en el callback.
 */
function accesoCuentaGoogle(string $correo, string $id = '100000000000000000001', array $raw = []): void
{
    Socialite::fake('google', (new SocialiteUser)
        ->map(['id' => $id, 'name' => 'Titular', 'email' => $correo, 'avatar' => null])
        ->setRaw(['email_verified' => true, ...$raw]));
}

/**
 * Cuenta registrada con correo y contraseña, sin verificar.
 */
function accesoCuentaSinVerificar(string $correo = 'titular@gmail.com'): User
{
    return UserFactory::new()->propietario()->unverified()->create(['email' => $correo, 'password' => ACCESO_CONTRASENA]);
}

describe('conflicto al entrar con Google con el correo de una cuenta sin verificar', function (): void {
    it('no asocia ni inicia sesión: lleva a la pantalla de elección', function (): void {
        $cuenta = accesoCuentaSinVerificar();
        $antes = $cuenta->refresh()->getAttributes();
        accesoCuentaGoogle('Titular@Gmail.com');

        $this->get(route('auth.google.callback'))->assertRedirect(route('auth.google.conflicto'));

        $this->assertGuest();
        expect($cuenta->refresh()->getAttributes())->toBe($antes)
            ->and(User::query()->count())->toBe(1);

        $this->get(route('auth.google.conflicto'))
            ->assertOk()
            ->assertSee('titular@gmail.com')
            ->assertSee(route('auth.google.conflicto.nueva'), false);
    });

    it('asocia Google y verifica el correo si demuestra que es suya con la contraseña', function (): void {
        $cuenta = accesoCuentaSinVerificar();
        accesoCuentaGoogle('titular@gmail.com');
        $this->get(route('auth.google.callback'));

        $this->post(route('auth.google.conflicto.contrasena'), ['password' => 'OtraContrasena2026'])
            ->assertSessionHasErrors(['password' => AccesoGoogleService::MENSAJE_CONTRASENA_INCORRECTA]);
        $this->assertGuest();
        expect($cuenta->refresh()->google_id)->toBeNull();

        $this->post(route('auth.google.conflicto.contrasena'), ['password' => ACCESO_CONTRASENA])
            ->assertRedirect(route('cliente.inicio'))
            ->assertSessionMissing(GoogleController::SESION_CONFLICTO);

        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta->refresh()->google_id)->toBe('100000000000000000001')
            ->and($cuenta->email_verified_at)->not->toBeNull()
            ->and(Hash::check(ACCESO_CONTRASENA, $cuenta->password))->toBeTrue();
    });

    it('empieza una cuenta vacía y cierra la anterior con todos sus accesos', function (): void {
        $intruso = accesoCuentaSinVerificar();
        $intruso->forceFill(['google_id' => '199999999999999999999', 'remember_token' => 'token-del-intruso'])->save();
        $fichaDelIntruso = PropietarioFactory::new()->create(['user_id' => $intruso->id, 'email' => null]);
        accesoCuentaGoogle('titular@gmail.com');
        $this->get(route('auth.google.callback'));

        $this->post(route('auth.google.conflicto.nueva'))->assertSessionHasErrors('confirmo');
        $this->assertGuest();

        $this->post(route('auth.google.conflicto.nueva'), ['confirmo' => '1'])
            ->assertRedirect(route('cliente.inicio'));

        $titular = User::query()->where('email', 'titular@gmail.com')->sole();
        $this->assertAuthenticatedAs($titular);
        expect($titular->isNot($intruso))->toBeTrue()
            ->and($titular->google_id)->toBe('100000000000000000001')
            ->and($titular->email_verified_at)->not->toBeNull()
            ->and($titular->propietarios()->exists())->toBeFalse()
            ->and($fichaDelIntruso->refresh()->user_id)->toBe($intruso->id);

        $intruso->refresh();
        expect($intruso->estado)->toBe('inactivo')
            ->and($intruso->email)->toEndWith('@correo-liberado.invalid')
            ->and($intruso->google_id)->toBeNull()
            ->and($intruso->remember_token)->not->toBe('token-del-intruso')
            ->and(Hash::check(ACCESO_CONTRASENA, $intruso->password))->toBeFalse()
            ->and(Auditoria::query()->where('accion', 'correo_cuenta_liberado')->sole()->entidad_id)->toBe($intruso->id);
    });

    it('cierra la sesión abierta en la cuenta anterior', function (): void {
        $intruso = accesoCuentaSinVerificar();
        $this->post(route('login.store'), ['email' => $intruso->email, 'password' => ACCESO_CONTRASENA]);
        $this->get(route('cliente.inicio'))->assertOk();
        $sesionDelIntruso = session()->all();

        $servicio = app(AccesoGoogleService::class);
        accesoCuentaGoogle('titular@gmail.com');
        $servicio->crearLiberandoCorreo($servicio->identidad(Socialite::driver('google')->user()));

        auth()->forgetGuards();
        $this->withSession($sesionDelIntruso)->get(route('cliente.inicio'))->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('no permite cerrar la cuenta existente si Google no administra el buzón', function (): void {
        $cuenta = accesoCuentaSinVerificar('titular@hotmail.com');
        accesoCuentaGoogle('titular@hotmail.com');
        $this->get(route('auth.google.callback'));

        $this->get(route('auth.google.conflicto'))->assertOk()->assertDontSee(route('auth.google.conflicto.nueva'), false);
        $this->post(route('auth.google.conflicto.nueva'), ['confirmo' => '1'])
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
        expect($cuenta->refresh())->estado->toBe('activo')->email->toBe('titular@hotmail.com')
            ->and(User::query()->count())->toBe(1);
    });

    it('no cierra la cuenta si se verificó mientras tanto', function (): void {
        $cuenta = accesoCuentaSinVerificar();
        accesoCuentaGoogle('titular@gmail.com');
        $this->get(route('auth.google.callback'));
        $cuenta->forceFill(['email_verified_at' => now()])->save();

        $this->post(route('auth.google.conflicto.nueva'), ['confirmo' => '1'])->assertSessionHasErrors('email');

        $this->assertGuest();
        expect($cuenta->refresh()->estado)->toBe('activo');
    });

    it('exige haber pasado por Google hace menos de 10 minutos', function (): void {
        $cuenta = accesoCuentaSinVerificar();
        $probar = fn () => $this->post(route('auth.google.conflicto.contrasena'), ['password' => ACCESO_CONTRASENA])
            ->assertRedirect(route('login'));

        $probar();
        accesoCuentaGoogle('titular@gmail.com');
        $this->get(route('auth.google.callback'));
        $this->travel(11)->minutes();
        $probar();
        $this->get(route('auth.google.conflicto'))->assertRedirect(route('login'));

        $this->assertGuest();
        expect($cuenta->refresh()->google_id)->toBeNull();
    });

    it('limita los intentos de contraseña a 5 por minuto', function (): void {
        accesoCuentaSinVerificar();
        accesoCuentaGoogle('titular@gmail.com');
        $this->get(route('auth.google.callback'));

        foreach (range(1, 5) as $intento) {
            $this->post(route('auth.google.conflicto.contrasena'), ['password' => "Incorrecta{$intento}"])->assertRedirect();
        }

        $this->post(route('auth.google.conflicto.contrasena'), ['password' => ACCESO_CONTRASENA])->assertTooManyRequests();
        $this->assertGuest();
    });
});

describe('vincular Google desde Mi cuenta', function (): void {
    it('vincula con solo el botón y permite entrar con Google', function (string $correoGoogle, bool $verifica): void {
        $cuenta = accesoCuentaSinVerificar();
        accesoCuentaGoogle($correoGoogle);

        $this->actingAs($cuenta)
            ->post(route('cliente.acceso.google.vincular'))
            ->assertRedirect();
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('cliente.acceso.show'))
            ->assertSessionHas('success')
            ->assertSessionHasNoErrors();

        expect($cuenta->refresh()->google_id)->toBe('100000000000000000001')
            ->and($cuenta->email)->toBe('titular@gmail.com')
            ->and($cuenta->email_verified_at !== null)->toBe($verifica)
            ->and(Auditoria::query()->where('accion', 'cuenta_google_asociada')->sole()->user_id)->toBe($cuenta->id);

        $this->post(route('logout'));
        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));
        $this->assertAuthenticatedAs($cuenta);
    })->with([
        'mismo correo: lo verifica' => ['titular@gmail.com', true],
        'otro correo: sigue sin verificar' => ['otro.correo@gmail.com', false],
    ]);

    it('ofrece vincular con un botón, sin pedir contraseña', function (): void {
        accesoCuentaGoogle('titular@gmail.com');

        $this->actingAs(accesoCuentaSinVerificar())
            ->get(route('cliente.acceso.show'))
            ->assertOk()
            ->assertSee('Vincular con Google')
            ->assertDontSee('name="password"', false);
    });

    it('ignora el callback sin una vinculación vigente de esa misma cuenta', function (Closure $marca): void {
        $cuenta = accesoCuentaSinVerificar();
        accesoCuentaGoogle('titular@gmail.com');

        $this->actingAs($cuenta)
            ->withSession([GoogleController::SESION_VINCULACION => $marca($cuenta)])
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('cliente.inicio'));

        expect($cuenta->refresh()->google_id)->toBeNull();
    })->with([
        'sin marca' => [fn (): mixed => null],
        'de otra cuenta' => [fn (User $cuenta): array => ['usuario_id' => $cuenta->id + 1, 'vence' => now()->addMinute()->getTimestamp()]],
        'vencida' => [fn (User $cuenta): array => ['usuario_id' => $cuenta->id, 'vence' => now()->subSecond()->getTimestamp()]],
    ]);

    it('rechaza una cuenta de Google que pertenece a otra cuenta', function (Closure $crearOtra): void {
        $crearOtra();
        $cuenta = accesoCuentaSinVerificar();
        accesoCuentaGoogle('otra@gmail.com');

        $this->actingAs($cuenta)->post(route('cliente.acceso.google.vincular'));
        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('cliente.acceso.show'))
            ->assertSessionHasErrors(['google' => AccesoGoogleService::MENSAJE_GOOGLE_EN_USO]);

        expect($cuenta->refresh()->google_id)->toBeNull();
    })->with([
        'mismo google_id' => [fn (): User => UserFactory::new()->propietario()->create(['google_id' => '100000000000000000001'])],
        'correo de otro cliente' => [fn (): User => UserFactory::new()->propietario()->create(['email' => 'otra@gmail.com'])],
        'correo del personal' => [fn (): User => UserFactory::new()->administrador()->create(['email' => 'Otra@Gmail.com'])],
    ]);

    it('niega la pantalla y la vinculación al personal', function (): void {
        $personal = UserFactory::new()->administrador()->create(['password' => ACCESO_CONTRASENA]);

        $this->actingAs($personal)->get(route('cliente.acceso.show'))->assertForbidden();
        $this->actingAs($personal)
            ->post(route('cliente.acceso.google.vincular'))
            ->assertForbidden();
    });
});

describe('desvincular Google', function (): void {
    it('quita Google con la contraseña y conserva la sesión y el acceso con contraseña', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['password' => ACCESO_CONTRASENA]);

        $this->actingAs($cuenta)->get(route('cliente.acceso.show'))->assertOk()->assertSee('Desvincular Google');
        $this->delete(route('cliente.acceso.google.desvincular'), ['password' => ACCESO_CONTRASENA])
            ->assertRedirect(route('cliente.acceso.show'))
            ->assertSessionHas('success');
        $this->get(route('cliente.acceso.show'))->assertOk()->assertSee('Sin vincular');

        expect($cuenta->refresh())->google_id->toBeNull()->avatar_url->toBeNull()
            ->and(Hash::check(ACCESO_CONTRASENA, $cuenta->password))->toBeTrue()
            ->and(Auditoria::query()->where('accion', 'cuenta_google_desvinculada')->sole()->entidad_id)->toBe($cuenta->id);
    });

    it('cierra las sesiones de otros dispositivos', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['password' => ACCESO_CONTRASENA]);
        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk();
        $otroDispositivo = session()->all();

        $this->delete(route('cliente.acceso.google.desvincular'), ['password' => ACCESO_CONTRASENA]);

        auth()->forgetGuards();
        $this->flushSession();
        $this->withSession($otroDispositivo)->get(route('cliente.inicio'))->assertRedirect(route('login'));
    });

    it('no deja sin acceso a quien solo entra con Google', function (): void {
        accesoCuentaGoogle('nueva@gmail.com');
        $this->get(route('auth.google.callback'));
        $cuenta = User::query()->where('email', 'nueva@gmail.com')->sole();

        $this->delete(route('cliente.acceso.google.desvincular'), ['password' => 'cualquiera'])
            ->assertSessionHasErrors('password');

        expect($cuenta->refresh()->google_id)->not->toBeNull();
    });

    it('limita los intentos de contraseña a 5 por minuto', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['password' => ACCESO_CONTRASENA]);

        foreach (range(1, 5) as $intento) {
            $this->actingAs($cuenta)->delete(route('cliente.acceso.google.desvincular'), ['password' => "Incorrecta{$intento}"]);
        }

        $this->delete(route('cliente.acceso.google.desvincular'), ['password' => ACCESO_CONTRASENA])->assertTooManyRequests();
        expect($cuenta->refresh()->google_id)->not->toBeNull();
    });
});

it('quita la cuenta de Google puesta por otra persona cuando el titular restablece la contraseña', function (?string $verificadoEn, bool $conserva): void {
    $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['email_verified_at' => $verificadoEn]);

    $this->post(route('password.update'), [
        'token' => Password::broker()->createToken($cuenta),
        'email' => $cuenta->email,
        'password' => 'NuevaContrasena2026',
        'password_confirmation' => 'NuevaContrasena2026',
    ])->assertSessionHasNoErrors();

    expect($cuenta->refresh()->google_id !== null)->toBe($conserva)
        ->and($cuenta->email_verified_at)->not->toBeNull();
})->with([
    'correo sin verificar' => [null, false],
    'correo ya verificado' => ['2026-12-01 10:00:00', true],
]);

describe('cuenta sin verificar sin correo saliente', function (): void {
    it('registra su ficha sin copiar el correo ni revelar que la clínica ya lo tiene', function (): void {
        $fichaClinica = PropietarioFactory::new()->create(['email' => 'titular@gmail.com', 'nombre' => 'Rogelio']);
        $cuenta = accesoCuentaSinVerificar();

        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk()->assertDontSee('Rogelio');
        $this->get(route('cliente.alta.create'))->assertOk();
        $this->post(route('cliente.alta.store'), ['nombre' => 'Rocío', 'telefono' => '5511223344'])
            ->assertSessionHasNoErrors();

        $ficha = Propietario::query()->where('nombre', 'Rocío')->sole();
        expect($ficha->email)->toBeNull()
            ->and($ficha->user_id)->toBe($cuenta->id)
            ->and($fichaClinica->refresh()->user_id)->toBeNull();
    });

    it('no puede solicitar la ficha de la clínica que tiene su correo', function (): void {
        PropietarioFactory::new()->create(['email' => 'titular@gmail.com']);

        $this->actingAs(accesoCuentaSinVerificar())
            ->post(route('cliente.vinculacion.solicitar'))
            ->assertSessionHasErrors('vinculacion');

        expect(VinculacionPropietario::query()->exists())->toBeFalse();
    });
});

it('aplica «Recordarme» solo a las cuentas de cliente', function (string $rol, bool $recuerda): void {
    $usuario = UserFactory::new()->{$rol}()->create(['password' => ACCESO_CONTRASENA]);

    $respuesta = $this->post(route('login.store'), [
        'email' => $usuario->email,
        'password' => ACCESO_CONTRASENA,
        'recordarme' => '1',
    ]);

    $this->assertAuthenticatedAs($usuario);
    $recuerda
        ? $respuesta->assertCookie(Auth::guard()->getRecallerName())
        : $respuesta->assertCookieMissing(Auth::guard()->getRecallerName());
})->with([
    'cliente' => ['propietario', true],
    'administrador' => ['administrador', false],
    'recepcionista' => ['recepcionista', false],
]);

describe('crear contraseña en una cuenta de Google', function (): void {
    it('permite después entrar con correo y contraseña', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['sin_contrasena' => true]);

        $this->actingAs($cuenta)->get(route('cliente.acceso.show'))->assertOk()->assertSee('Crear contraseña');
        $this->put(route('cliente.acceso.contrasena'), ['password_nueva' => ACCESO_CONTRASENA, 'password_nueva_confirmation' => ACCESO_CONTRASENA])
            ->assertRedirect(route('cliente.acceso.show'))
            ->assertSessionHas('success');

        expect($cuenta->refresh()->sin_contrasena)->toBeFalse();

        $this->post(route('logout'));
        $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => ACCESO_CONTRASENA]);
        $this->assertAuthenticatedAs($cuenta);
    });

    it('pide la contraseña actual para cambiarla', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['password' => ACCESO_CONTRASENA]);
        $nueva = ['password_nueva' => 'OtraContrasena2026', 'password_nueva_confirmation' => 'OtraContrasena2026'];

        $this->actingAs($cuenta)
            ->put(route('cliente.acceso.contrasena'), ['contrasena_actual' => 'Incorrecta2026', ...$nueva])
            ->assertSessionHasErrors('contrasena_actual');
        expect(Hash::check(ACCESO_CONTRASENA, $cuenta->refresh()->password))->toBeTrue();

        $this->put(route('cliente.acceso.contrasena'), ['contrasena_actual' => ACCESO_CONTRASENA, ...$nueva])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Contraseña actualizada.');
        expect(Hash::check('OtraContrasena2026', $cuenta->refresh()->password))->toBeTrue();

        $this->get(route('cliente.acceso.show'))->assertOk()->assertSee('Cambiar contraseña');
        $this->assertAuthenticatedAs($cuenta);
    });
});
