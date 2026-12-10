<?php

/**
 * Límite `cliente-pago-retorno` del regreso desde Checkout Pro.
 *
 * El retorno tiene cupo propio (20/min por cuenta): frena el sondeo de
 * referencias externas sin consumir el cupo de `cliente-pago`.
 */

use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('responde 429 a la vigésima primera solicitud de retorno del minuto de la misma cuenta', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();

    foreach (range(1, 20) as $intento) {
        $this->actingAs($cuenta)
            ->get(route('cliente.pagos.retorno'))
            ->assertSessionHasErrors('external_reference');
    }

    $this->actingAs($cuenta)
        ->get(route('cliente.pagos.retorno'))
        ->assertTooManyRequests();
});

it('no comparte el contador del retorno con el límite cliente-pago', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();

    foreach (range(1, 5) as $intento) {
        $this->actingAs($cuenta)->post(route('cliente.citas.store'), []);
    }

    $this->actingAs($cuenta)->post(route('cliente.citas.store'), [])->assertTooManyRequests();

    $this->actingAs($cuenta)
        ->get(route('cliente.pagos.retorno'))
        ->assertSessionHasErrors('external_reference');
});
