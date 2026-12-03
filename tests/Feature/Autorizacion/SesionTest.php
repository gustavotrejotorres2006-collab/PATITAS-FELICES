<?php

/**
 * Ciclo de vida de la sesión en `AuthenticatedSessionController`:
 * el login exitoso regenera el id de sesión (contra la fijación de sesión) y el
 * logout invalida la sesión y regenera el token CSRF.
 *
 * En las pruebas la aplicación no se reinicia entre peticiones: el guard conserva
 * al usuario cargado y el `Store` de sesión (driver `array`) conserva sus atributos
 * en memoria. `sesionNuevaPeticion()` descarta ambos para que cada petición
 * recupere la sesión solo a partir de la cookie enviada, como un navegador.
 */

use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Envía una petición como si fuera un proceso nuevo, con la cookie de sesión indicada.
 *
 * @param  array<string, string>  $datos
 */
function sesionNuevaPeticion(TestCase $prueba, string $metodo, string $url, string $idSesion, array $datos = []): TestResponse
{
    app('auth')->forgetGuards();
    app('session.store')->flush();

    return $prueba->withCookie(config('session.cookie'), $idSesion)->{$metodo}($url, $datos);
}

/**
 * Abre el formulario de login y devuelve el id de la sesión anónima creada.
 */
function sesionAnonima(TestCase $prueba): string
{
    $prueba->get(route('login'))->assertOk();

    return session()->getId();
}

/**
 * Inicia sesión desde la sesión anónima indicada y devuelve el id resultante.
 */
function sesionIniciar(TestCase $prueba, User $usuario, string $idAnonimo): string
{
    sesionNuevaPeticion($prueba, 'post', route('login.store'), $idAnonimo, [
        'email' => $usuario->email,
        'password' => 'password',
    ])->assertRedirect(route('portal.dashboard'))->assertSessionHasNoErrors();

    return session()->getId();
}

it('regenera el id de sesión y el token al iniciar sesión sobre la misma sesión anónima', function (): void {
    $usuario = UserFactory::new()->administrador()->create();
    $idAnonimo = sesionAnonima($this);
    $tokenAnonimo = session()->token();
    // El marcador demuestra que el login continuó la sesión anónima (no abrió una nueva).
    session()->put('marcador_sesion_anonima', 'conservado');
    session()->save();

    $idAutenticado = sesionIniciar($this, $usuario, $idAnonimo);

    expect(session('marcador_sesion_anonima'))->toBe('conservado')
        ->and($idAutenticado)->not->toBe($idAnonimo)
        ->and(session()->token())->not->toBe($tokenAnonimo);
    $this->assertAuthenticatedAs($usuario);
});

it('no autentica a quien conserve el id de sesión anterior al login', function (): void {
    $usuario = UserFactory::new()->administrador()->create();
    $idAnonimo = sesionAnonima($this);
    $idAutenticado = sesionIniciar($this, $usuario, $idAnonimo);

    sesionNuevaPeticion($this, 'get', route('portal.dashboard'), $idAutenticado)->assertOk();
    sesionNuevaPeticion($this, 'get', route('portal.dashboard'), $idAnonimo)->assertRedirect(route('login'));
});

it('invalida la sesión y regenera el token al cerrar sesión', function (): void {
    $usuario = UserFactory::new()->administrador()->create();
    $idAutenticado = sesionIniciar($this, $usuario, sesionAnonima($this));
    $tokenAutenticado = session()->token();

    sesionNuevaPeticion($this, 'post', route('logout'), $idAutenticado)->assertRedirect(route('home'));

    $this->assertGuest();
    expect(session()->getId())->not->toBe($idAutenticado)
        ->and(session()->token())->not->toBe($tokenAutenticado);

    sesionNuevaPeticion($this, 'get', route('portal.dashboard'), $idAutenticado)->assertRedirect(route('login'));
});
