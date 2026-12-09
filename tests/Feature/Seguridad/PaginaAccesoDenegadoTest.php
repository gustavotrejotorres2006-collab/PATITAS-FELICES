<?php

/**
 * Página 403: solo muestra el mensaje de la excepción cuando pertenece a la
 * lista blanca de mensajes conocidos de la aplicación; cualquier otro texto
 * (por ejemplo, con datos internos) o el genérico en inglés de Laravel se
 * sustituye por el mensaje por defecto en español.
 */

use App\Models\User;
use App\Services\UserService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const MENSAJE_403_POR_DEFECTO = 'No tienes permiso para acceder a esta página. Si crees que es un error, consulta con la administración de la clínica.';

it('shows the role middleware message to a user without the required role', function () {
    $recepcionista = User::factory()->recepcionista()->create();

    $response = $this->actingAs($recepcionista)->get(route('portal.dashboard'));

    $response->assertForbidden()
        ->assertSee('No tienes permisos para acceder a esta sección.')
        ->assertDontSee(MENSAJE_403_POR_DEFECTO);
});

it('shows a whitelisted authorization exception message', function () {
    Route::middleware('web')->get('/_prueba/403-conocido', function (): never {
        throw new AuthorizationException(UserService::MENSAJE_CUENTA_NO_GESTIONABLE);
    });

    $response = $this->get('/_prueba/403-conocido');

    $response->assertForbidden()
        ->assertSee(UserService::MENSAJE_CUENTA_NO_GESTIONABLE)
        ->assertDontSee(MENSAJE_403_POR_DEFECTO);
});

it('hides an unknown exception message and shows the default text', function () {
    $mensajeInterno = 'Fallo en SELECT * FROM users WHERE id = 7 (token=abc123)';

    Route::middleware('web')->get('/_prueba/403-desconocido', function () use ($mensajeInterno): never {
        abort(403, $mensajeInterno);
    });

    $response = $this->get('/_prueba/403-desconocido');

    $response->assertForbidden()
        ->assertSee(MENSAJE_403_POR_DEFECTO)
        ->assertDontSee($mensajeInterno)
        ->assertDontSee('token=abc123');
});

it('replaces the generic Laravel message with the default text', function () {
    Route::middleware('web')->get('/_prueba/403-generico', function (): never {
        throw new AuthorizationException;
    });

    $response = $this->get('/_prueba/403-generico');

    $response->assertForbidden()
        ->assertSee(MENSAJE_403_POR_DEFECTO)
        ->assertDontSee('This action is unauthorized.');
});
