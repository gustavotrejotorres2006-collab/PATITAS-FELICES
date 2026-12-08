<?php

/**
 * Navegación desde la ficha del propietario hacia la ficha de cada mascota
 * (`portal/propietarios/show.blade.php`):
 *
 * - Cada tarjeta de mascota enlaza a `portal.mascotas.show`.
 * - La Recepcionista puede seguir el enlace, pero no ve enlaces de edición.
 */

use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('enlaza desde la ficha del propietario a la ficha de cada mascota para la Recepcionista', function (): void {
    $propietario = PropietarioFactory::new()->conMascotas(2)->create();
    $mascotas = $propietario->mascotas()->get();
    $this->actingAs(UserFactory::new()->recepcionista()->create());

    $respuesta = $this->get(route('portal.propietarios.show', $propietario))->assertOk();

    foreach ($mascotas as $mascota) {
        $respuesta->assertSee('href="'.route('portal.mascotas.show', $mascota).'"', false)
            ->assertDontSee(route('portal.mascotas.edit', $mascota), false);

        $this->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee($mascota->nombre);
    }

    $respuesta->assertDontSee(route('portal.propietarios.edit', $propietario), false);
});

it('enlaza desde la ficha del propietario a la ficha de la mascota para el Administrador', function (): void {
    $propietario = PropietarioFactory::new()->conMascotas()->create();
    $mascota = $propietario->mascotas()->first();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.propietarios.show', $propietario))
        ->assertOk()
        ->assertSee('href="'.route('portal.mascotas.show', $mascota).'"', false);
});
