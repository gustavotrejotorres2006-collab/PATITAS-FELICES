<?php

/**
 * Inicio de sesión con Google de las cuentas de cliente (fase 2).
 *
 * - Las rutas `auth.google.*` responden 404 sin `client_id`/`client_secret`
 *   y la vista de inicio de sesión solo muestra el botón con `client_id`.
 * - El callback rechaza la cancelación, los fallos de Socialite y los correos
 *   que Google no marca como verificados.
 * - `AccesoGoogleService::resolverCuenta()`: alta de Propietario, rechazo del
 *   personal, asociación de cuentas existentes y entrada por `google_id`.
 * - `AccesoGoogleService::fichaSugerida()`: solo una coincidencia exacta.
 * - Límite `login-google` (10/min por IP) y middleware `guest`.
 */

use App\Http\Controllers\Auth\GoogleController;
use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use App\Services\AccesoGoogleService;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\GoogleProvider;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

    config()->set('services.google', [
        'client_id' => 'client-id-de-prueba',
        'client_secret' => 'client-secret-de-prueba',
        'redirect' => 'http://localhost/auth/google/callback',
    ]);
});

/**
 * Usuario de Google con correo verificado salvo que `$raw` indique otra cosa.
 *
 * @param  array<string, mixed>  $datos
 * @param  array<string, mixed>  $raw
 */
function accesoGoogleUsuario(array $datos = [], array $raw = ['email_verified' => true]): SocialiteUser
{
    return (new SocialiteUser)
        ->map([
            'id' => '109876543210987654321',
            'name' => 'Lucía Ramírez',
            'email' => 'lucia.ramirez@example.com',
            'avatar' => 'https://lh3.googleusercontent.com/a/foto-nueva',
            ...$datos,
        ])
        ->setRaw($raw);
}

/**
 * Registra en Socialite el usuario que devolverá Google en el callback.
 *
 * @param  array<string, mixed>  $datos
 * @param  array<string, mixed>  $raw
 */
function accesoGoogleFingir(array $datos = [], array $raw = ['email_verified' => true]): SocialiteUser
{
    $usuario = accesoGoogleUsuario($datos, $raw);
    Socialite::fake('google', $usuario);

    return $usuario;
}

/**
 * Rol Propietario existente (lo crea la migración de la fase 1).
 */
function accesoGoogleRolPropietario(): Role
{
    return Role::query()->whereRaw('LOWER(nombre) = ?', ['propietario'])->firstOrFail();
}

describe('configuración', function (): void {
    it('responde 404 en ambas rutas si falta la credencial de Google', function (string $clave, string $ruta): void {
        config()->set("services.google.{$clave}", null);
        accesoGoogleFingir();

        $this->get(route($ruta))->assertNotFound();

        expect(User::query()->where('email', 'lucia.ramirez@example.com')->exists())->toBeFalse();
    })->with(['client_id', 'client_secret'])->with(['auth.google.redirect', 'auth.google.callback']);

    it('muestra «Continuar con Google» en el inicio de sesión con client_id y client_secret', function (): void {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Continuar con Google')
            ->assertSee(route('auth.google.redirect'), false);
    });

    it('oculta «Continuar con Google» si falta una de las credenciales', function (string $clave): void {
        config()->set("services.google.{$clave}", '');

        $this->get(route('login'))
            ->assertOk()
            ->assertDontSee('Continuar con Google')
            ->assertDontSee(route('auth.google.redirect'), false);
    })->with(['client_id', 'client_secret']);
});

describe('redirección y errores de Google', function (): void {
    it('redirige al invitado hacia Google', function (): void {
        Socialite::fake('google');

        $this->get(route('auth.google.redirect'))->assertRedirect();
    });

    it('redirige a Google con PKCE S256 y guarda el code_verifier en la sesión', function (): void {
        $respuesta = $this->get(route('auth.google.redirect'))->assertRedirect();

        parse_str((string) parse_url($respuesta->headers->get('Location'), PHP_URL_QUERY), $parametros);
        $verificador = session('code_verifier');

        expect($verificador)->toBeString()->not->toBeEmpty()
            ->and($parametros)
            ->toHaveKey('code_challenge_method', 'S256')
            ->toHaveKey('code_challenge', rtrim(strtr(base64_encode(hash('sha256', $verificador, true)), '+/', '-_'), '='));
    });

    it('vuelve al inicio de sesión sin datos personales en el log si falla la base de datos', function (): void {
        accesoGoogleFingir();
        Log::spy();
        $this->mock(AccesoGoogleService::class)
            ->shouldReceive('resolverCuenta')
            ->once()
            ->andThrow(new QueryException('sqlite', 'select * from users where email = ?', ['lucia.ramirez@example.com'], new RuntimeException('fallo')));

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => GoogleController::MENSAJE_ERROR_GOOGLE]);

        $this->assertGuest();
        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $mensaje, array $contexto): bool => $contexto === ['excepcion' => QueryException::class]
                && ! str_contains($mensaje.json_encode($contexto), 'lucia'));
    });

    it('vuelve al inicio de sesión si el usuario cancela en Google', function (): void {
        accesoGoogleFingir();

        $this->get(route('auth.google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => GoogleController::MENSAJE_ERROR_GOOGLE]);

        $this->assertGuest();
        expect(User::query()->where('email', 'lucia.ramirez@example.com')->exists())->toBeFalse();
    });

    it('vuelve al inicio de sesión si Socialite lanza InvalidStateException', function (): void {
        Socialite::fake('google', fn () => throw new InvalidStateException);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => GoogleController::MENSAJE_ERROR_GOOGLE]);

        $this->assertGuest();
    });
});

describe('verificación del correo', function (): void {
    it('rechaza el correo que Google no marca como verificado', function (array $raw): void {
        accesoGoogleFingir(raw: $raw);
        $cuentas = User::query()->count();

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_CORREO_NO_VERIFICADO]);

        $this->assertGuest();
        expect(User::query()->count())->toBe($cuentas);
    })->with([
        'ausente' => [[]],
        'false' => [['email_verified' => false]],
        "'false'" => [['email_verified' => 'false']],
    ]);

    it("acepta email_verified como el texto 'true'", function (): void {
        accesoGoogleFingir(raw: ['email_verified' => 'true']);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $this->assertAuthenticated();
    });

    it('rechaza con el mensaje genérico si Google no envía id o correo', function (array $datos): void {
        accesoGoogleFingir($datos);
        $cuentas = User::query()->count();

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
        expect(User::query()->count())->toBe($cuentas);
    })->with([
        'sin id' => [['id' => '  ']],
        'sin correo' => [['email' => '']],
    ]);
});

describe('alta de una cuenta nueva', function (): void {
    it('crea la cuenta de Propietario activa, la audita sin datos personales e inicia sesión', function (): void {
        $this->freezeSecond();
        $ficha = PropietarioFactory::new()->create(['email' => 'cliente.nuevo@example.com']);
        accesoGoogleFingir([
            'id' => '111222333444555666777',
            'name' => 'Cliente Nuevo',
            'email' => '  Cliente.Nuevo@Example.COM ',
        ]);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $cuenta = User::query()->where('email', 'cliente.nuevo@example.com')->sole();

        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta)
            ->name->toBe('Cliente Nuevo')
            ->estado->toBe('activo')
            ->role_id->toBe(accesoGoogleRolPropietario()->id)
            ->google_id->toBe('111222333444555666777')
            ->avatar_url->toBe('https://lh3.googleusercontent.com/a/foto-nueva')
            ->and($cuenta->email_verified_at?->equalTo(now()))->toBeTrue()
            ->and($ficha->refresh()->user_id)->toBeNull()
            ->and(Propietario::query()->where('user_id', $cuenta->id)->exists())->toBeFalse();

        $auditoria = Auditoria::query()->where('accion', 'cuenta_cliente_registrada')->sole();
        $valores = json_encode([$auditoria->datos_anteriores, $auditoria->datos_nuevos]);

        expect($auditoria)
            ->entidad->toBe('usuario')
            ->entidad_id->toBe($cuenta->id)
            ->user_id->toBe($cuenta->id)
            ->ip->toBe('127.0.0.1')
            ->and($valores)
            ->not->toContain('cliente.nuevo')
            ->not->toContain('Cliente Nuevo')
            ->not->toContain('111222333444555666777');
    });

    it('no permite iniciar sesión con contraseña en la cuenta creada', function (): void {
        accesoGoogleFingir();
        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));
        $cuenta = User::query()->where('email', 'lucia.ramirez@example.com')->sole();
        auth()->logout();

        foreach (['password', '', $cuenta->google_id] as $contrasena) {
            expect(Hash::check($contrasena, $cuenta->password))->toBeFalse();
        }

        $this->post(route('login.store'), ['email' => $cuenta->email, 'password' => 'password'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    });

    it('usa el prefijo del correo como nombre si Google no envía uno', function (): void {
        accesoGoogleFingir(['name' => '   ']);

        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));

        expect(User::query()->where('email', 'lucia.ramirez@example.com')->sole()->name)->toBe('lucia.ramirez');
    });

    it('rechaza el alta si el rol Propietario está desactivado', function (): void {
        accesoGoogleRolPropietario()->update(['activo' => false]);
        accesoGoogleFingir();

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
        expect(User::query()->where('email', 'lucia.ramirez@example.com')->exists())->toBeFalse();
    });

    it('regenera la sesión al iniciar sesión con Google', function (): void {
        $idAnterior = Str::random(40);
        accesoGoogleFingir();

        $this->withCookie(config('session.cookie'), $idAnterior)
            ->get(route('auth.google.callback'))
            ->assertRedirect(route('cliente.inicio'));

        expect(session()->getId())->not->toBe($idAnterior);
    });
});

describe('correo del personal', function (): void {
    it('rechaza el correo de una cuenta del personal sin modificarla', function (Closure $crearCuenta): void {
        $cuenta = $crearCuenta()->forceFill(['email' => 'personal@clinica.test']);
        $cuenta->save();
        accesoGoogleFingir(['email' => 'PERSONAL@clinica.test']);
        $antes = $cuenta->refresh()->getAttributes();

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_CUENTA_PERSONAL]);

        $this->assertGuest();
        expect($cuenta->refresh()->getAttributes())->toBe($antes)
            ->and(User::query()->whereRaw('LOWER(email) = ?', ['personal@clinica.test'])->count())->toBe(1)
            ->and(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
        'administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
        'veterinario' => [fn (): User => UserFactory::new()->veterinario()->create()],
        'sin rol' => [fn (): User => UserFactory::new()->create()],
    ]);

    it('rechaza el correo del personal guardado con mayúsculas y no crea otra cuenta', function (): void {
        $cuenta = UserFactory::new()->veterinario()->create(['email' => 'Ana@Clinica.mx']);
        accesoGoogleFingir(['email' => 'ana@clinica.mx']);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_CUENTA_PERSONAL]);

        $this->assertGuest();
        expect(User::query()->whereRaw('LOWER(email) = ?', ['ana@clinica.mx'])->count())->toBe(1)
            ->and($cuenta->refresh()->google_id)->toBeNull();
    });
});

describe('cuenta de Propietario existente sin google_id', function (): void {
    it('asocia la cuenta de Google si el correo está verificado y Google es autoridad del correo, audita e inicia sesión', function (string $correo, string $correoGoogle, array $raw): void {
        $this->freezeSecond();
        $verificadoEn = now()->subDay();
        $cuenta = UserFactory::new()->propietario()->create(['email' => $correo, 'email_verified_at' => $verificadoEn]);
        accesoGoogleFingir(['id' => '100000000000000000001', 'email' => $correoGoogle], ['email_verified' => true, ...$raw]);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta->refresh())
            ->google_id->toBe('100000000000000000001')
            ->avatar_url->toBe('https://lh3.googleusercontent.com/a/foto-nueva')
            ->and($cuenta->email_verified_at?->equalTo($verificadoEn))->toBeTrue()
            ->and(User::query()->count())->toBe(1);

        expect(Auditoria::query()->where('accion', 'cuenta_google_asociada')->sole())
            ->entidad_id->toBe($cuenta->id)
            ->user_id->toBe($cuenta->id)
            ->datos_anteriores->toBe(['google_asociado' => false])
            ->datos_nuevos->toBe(['google_asociado' => true]);
    })->with([
        'gmail.com' => ['cliente@gmail.com', 'Cliente@Gmail.com', []],
        'googlemail.com' => ['cliente@googlemail.com', 'cliente@googlemail.com', []],
        'hd igual al dominio' => ['cliente@empresa.mx', 'cliente@empresa.mx', ['hd' => 'empresa.mx']],
        'hd con otras mayúsculas' => ['cliente@empresa.mx', 'Cliente@Empresa.MX', ['hd' => 'EMPRESA.mx']],
        'cuenta guardada con mayúsculas' => ['Cliente.Mayus@Gmail.com', 'cliente.mayus@gmail.com', []],
    ]);

    it('reclama la cuenta con el correo sin verificar: verifica, invalida la contraseña anterior y rota remember_token', function (): void {
        $this->freezeSecond();
        $cuenta = UserFactory::new()->propietario()->unverified()->create([
            'email' => 'victima@gmail.com',
            'password' => 'ContrasenaDelIntruso1',
            'remember_token' => 'token-del-intruso',
        ]);
        accesoGoogleFingir(['id' => '100000000000000000009', 'email' => 'victima@gmail.com'], ['email_verified' => true]);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $this->assertAuthenticatedAs($cuenta);
        $cuenta->refresh();
        expect($cuenta)
            ->google_id->toBe('100000000000000000009')
            ->remember_token->not->toBe('token-del-intruso')
            ->and($cuenta->email_verified_at?->equalTo(now()))->toBeTrue()
            ->and(Hash::check('ContrasenaDelIntruso1', $cuenta->password))->toBeFalse()
            ->and(User::query()->count())->toBe(1);

        expect(Auditoria::query()->where('accion', 'cuenta_google_asociada')->sole()->datos_nuevos)
            ->toBe(['google_asociado' => true, 'correo_verificado' => true, 'contrasena_invalidada' => true]);

        auth()->logout();
        $this->post(route('login.store'), ['email' => 'victima@gmail.com', 'password' => 'ContrasenaDelIntruso1'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    });

    it('cierra la sesión que el intruso abrió con la contraseña anterior', function (): void {
        $cuenta = UserFactory::new()->propietario()->unverified()->create([
            'email' => 'victima@gmail.com',
            'password' => 'ContrasenaDelIntruso1',
        ]);

        $this->post(route('login.store'), ['email' => 'victima@gmail.com', 'password' => 'ContrasenaDelIntruso1']);
        $this->get(route('verification.notice'))->assertOk();
        $sesionDelIntruso = session()->all();

        app(AccesoGoogleService::class)->resolverCuenta(
            accesoGoogleUsuario(['id' => '100000000000000000009', 'email' => 'victima@gmail.com']),
        );

        auth()->forgetGuards();
        $this->withSession($sesionDelIntruso)
            ->get(route('verification.notice'))
            ->assertRedirect(route('login'));
        $this->assertGuest();
    });

    it('conserva la contraseña de una cuenta ya verificada al asociar Google', function (): void {
        $cuenta = UserFactory::new()->propietario()->create([
            'email' => 'cliente@gmail.com',
            'password' => 'ContrasenaPropia2026',
            'remember_token' => 'token-propio',
        ]);
        accesoGoogleFingir(['id' => '100000000000000000010', 'email' => 'cliente@gmail.com'], ['email_verified' => true]);

        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));

        $cuenta->refresh();
        expect(Hash::check('ContrasenaPropia2026', $cuenta->password))->toBeTrue()
            ->and($cuenta->remember_token)->toBe('token-propio');
    });

    it('no asocia la cuenta si Google no es autoridad del correo', function (array $raw): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@empresa.mx']);
        $antes = $cuenta->refresh()->getAttributes();
        accesoGoogleFingir(['email' => 'cliente@empresa.mx'], ['email_verified' => true, ...$raw]);

        $this->get(route('auth.google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
        expect($cuenta->refresh()->getAttributes())->toBe($antes)
            ->and(User::query()->count())->toBe(1)
            ->and(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'dominio ajeno sin hd' => [[]],
        'hd distinto del dominio' => [['hd' => 'otra-empresa.mx']],
        'hd de un subdominio' => [['hd' => 'mail.empresa.mx']],
    ]);

    it('rechaza con el mensaje genérico la cuenta inactiva o con rol desactivado', function (Closure $preparar): void {
        $cuenta = $preparar(UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']));
        accesoGoogleFingir(['email' => 'cliente@example.com']);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
        expect($cuenta->refresh()->google_id)->toBeNull()
            ->and(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'cuenta inactiva' => [fn (User $cuenta): User => tap($cuenta, fn (User $c) => $c->forceFill(['estado' => 'inactivo'])->save())],
        'rol desactivado' => [function (User $cuenta): User {
            accesoGoogleRolPropietario()->update(['activo' => false]);

            return $cuenta;
        }],
    ]);

    it('rechaza la cuenta asociada a otra cuenta de Google', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['email' => 'cliente@example.com']);
        $googleIdOriginal = $cuenta->google_id;
        accesoGoogleFingir(['id' => '199999999999999999999', 'email' => 'cliente@example.com']);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_OTRA_CUENTA_GOOGLE]);

        $this->assertGuest();
        expect($cuenta->refresh()->google_id)->toBe($googleIdOriginal);
    });
});

describe('cuenta con google_id conocido', function (): void {
    it('entra por google_id aunque el correo de Google cambie y actualiza el avatar', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create(['email' => 'cliente@example.com']);
        accesoGoogleFingir(['id' => $cuenta->google_id, 'email' => 'otro.correo@example.com']);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('cliente.inicio'));

        $this->assertAuthenticatedAs($cuenta);
        expect($cuenta->refresh())
            ->email->toBe('cliente@example.com')
            ->avatar_url->toBe('https://lh3.googleusercontent.com/a/foto-nueva')
            ->and(User::query()->count())->toBe(1);
    });

    it('rechaza con el mensaje genérico si la cuenta ya no es un Propietario activo', function (Closure $preparar): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create();
        $preparar($cuenta);
        accesoGoogleFingir(['id' => $cuenta->google_id, 'email' => $cuenta->email]);

        $this->get(route('auth.google.callback'))
            ->assertSessionHasErrors(['email' => AccesoGoogleService::MENSAJE_GENERICO]);

        $this->assertGuest();
    })->with([
        'cuenta inactiva' => [fn (User $cuenta) => $cuenta->forceFill(['estado' => 'inactivo'])->save()],
        'rol del personal' => [fn (User $cuenta) => $cuenta->forceFill([
            'role_id' => UserFactory::new()->administrador()->create()->role_id,
        ])->save()],
    ]);

    it('conserva el avatar si Google envía uno no https o demasiado largo', function (string $avatar): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create();
        $avatarOriginal = $cuenta->avatar_url;
        accesoGoogleFingir(['id' => $cuenta->google_id, 'email' => $cuenta->email, 'avatar' => $avatar]);

        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));

        expect($cuenta->refresh()->avatar_url)->toBe($avatarOriginal);
    })->with([
        'http' => ['http://lh3.googleusercontent.com/a/foto-nueva'],
        'más de 2048 caracteres' => ['https://lh3.googleusercontent.com/a/'.str_repeat('a', 2049 - 36)],
    ]);

    it('acepta un avatar https de exactamente 2048 caracteres', function (): void {
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create();
        $avatar = 'https://lh3.googleusercontent.com/a/'.str_repeat('a', 2048 - 36);
        accesoGoogleFingir(['id' => $cuenta->google_id, 'email' => $cuenta->email, 'avatar' => $avatar]);

        $this->get(route('auth.google.callback'))->assertRedirect(route('cliente.inicio'));

        expect(strlen($avatar))->toBe(2048)
            ->and($cuenta->refresh()->avatar_url)->toBe($avatar);
    });
});

describe('AccesoGoogleService::fichaSugerida', function (): void {
    it('sugiere la única ficha activa, sin cuenta y sin fusionar con el mismo correo', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $ficha = PropietarioFactory::new()->create(['email' => 'CLIENTE@example.com']);
        PropietarioFactory::new()->create(['email' => 'otro@example.com']);

        expect(app(AccesoGoogleService::class)->fichaSugerida($cuenta)?->is($ficha))->toBeTrue();
    });

    it('no sugiere ninguna ficha si la coincidencia no es utilizable o no es única', function (Closure $crearFichas): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'cliente@example.com']);
        $crearFichas();

        expect(app(AccesoGoogleService::class)->fichaSugerida($cuenta))->toBeNull();
    })->with([
        'ficha con cuenta' => [fn () => PropietarioFactory::new()->create([
            'email' => 'cliente@example.com',
            'user_id' => UserFactory::new()->propietario()->create()->id,
        ])],
        'ficha fusionada' => [fn () => PropietarioFactory::new()
            ->fusionadoEn(PropietarioFactory::new()->create(['email' => 'destino@example.com']))
            ->create(['email' => 'cliente@example.com', 'estado' => 'activo'])],
        'ficha inactiva' => [fn () => PropietarioFactory::new()->inactivo()->create(['email' => 'cliente@example.com'])],
        'dos coincidencias' => [fn () => PropietarioFactory::new()->count(2)->create(['email' => 'cliente@example.com'])],
        'ficha registrada en el portal' => [fn () => PropietarioFactory::new()->desdePortal()->create(['email' => 'cliente@example.com'])],
    ]);
});

describe('límite de peticiones y middleware guest', function (): void {
    it('responde 429 a la petición 11 del minuto compartida entre ambas rutas', function (): void {
        Socialite::fake('google');

        foreach (range(1, 10) as $intento) {
            $this->get(route('auth.google.redirect'))->assertRedirect();
        }

        $this->get(route('auth.google.callback'))->assertTooManyRequests();
    });

    it('redirige al usuario autenticado fuera de las rutas de Google', function (string $ruta): void {
        Socialite::fake('google', fn () => throw new RuntimeException('No debe consultarse a Google.'));
        $cuenta = UserFactory::new()->propietario()->conGoogle()->create();

        $this->actingAs($cuenta)
            ->get(route($ruta))
            ->assertRedirect(route('cliente.inicio'));

        $this->assertAuthenticatedAs($cuenta);
    })->with(['auth.google.redirect', 'auth.google.callback']);
});

/*
 * Regresión: el callback debe activar PKCE igual que la redirección. Sin
 * `enablePKCE()` Socialite no envía el `code_verifier` de la sesión y Google
 * rechaza el canje con `invalid_grant` (falló en producción el 2026-12-10).
 * Se usa el proveedor real con un cliente HTTP simulado, sin `Socialite::fake`.
 */
it('envía el code_verifier de la sesión al canjear el código de Google', function (): void {
    $historial = [];
    $pila = HandlerStack::create(new MockHandler([
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'access_token' => 'token-de-prueba',
            'expires_in' => 3600,
            'token_type' => 'Bearer',
        ])),
        new Response(200, ['Content-Type' => 'application/json'], json_encode([
            'sub' => '109876543210987654321',
            'name' => 'Lucía Ramírez',
            'email' => 'lucia.ramirez@example.com',
            'email_verified' => true,
            'picture' => 'https://lh3.googleusercontent.com/a/foto',
        ])),
    ]));
    $pila->push(Middleware::history($historial));
    accesoGoogleProveedorReal($pila);

    $this->withSession(['state' => 'estado-de-prueba', 'code_verifier' => 'verificador-de-prueba'])
        ->get(route('auth.google.callback', ['state' => 'estado-de-prueba', 'code' => 'codigo-de-prueba']))
        ->assertRedirect(route('cliente.inicio'));

    parse_str((string) $historial[0]['request']->getBody(), $campos);
    expect($campos['code_verifier'] ?? null)->toBe('verificador-de-prueba');
    $this->assertAuthenticated();
});

it('registra el error que devuelve Google sin datos sensibles', function (): void {
    Log::spy();
    $pila = HandlerStack::create(new MockHandler([
        new Response(400, ['Content-Type' => 'application/json'], json_encode([
            'error' => 'invalid_grant',
            'error_description' => 'Missing code verifier.',
        ])),
    ]));
    accesoGoogleProveedorReal($pila);

    $this->withSession(['state' => 'estado-de-prueba', 'code_verifier' => 'verificador-de-prueba'])
        ->get(route('auth.google.callback', ['state' => 'estado-de-prueba', 'code' => 'codigo-de-prueba']))
        ->assertRedirect(route('login'));

    Log::shouldHaveReceived('warning')->withArgs(fn (string $mensaje, array $contexto): bool => $contexto['estado'] === 400
        && $contexto['error'] === 'invalid_grant'
        && ! str_contains(json_encode($contexto), 'codigo-de-prueba'));
    $this->assertGuest();
});

/**
 * Registra el proveedor real de Google con un cliente HTTP simulado. Se
 * construye de forma diferida para que tome la petición (y su sesión) del
 * callback, como en producción.
 */
function accesoGoogleProveedorReal(HandlerStack $pila): void
{
    Socialite::forgetDrivers();
    Socialite::extend('google', function () use ($pila): GoogleProvider {
        $proveedor = Socialite::buildProvider(GoogleProvider::class, config('services.google'));
        $proveedor->setHttpClient(new Client(['handler' => $pila]));

        return $proveedor;
    });
}
