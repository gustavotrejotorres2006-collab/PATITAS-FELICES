<?php

/**
 * Limitadores de peticiones con nombre del portal (`AppServiceProvider`).
 *
 * Cada grupo de rutas lleva su propio contador por usuario:
 * - `agenda-clientes` (60/min): JSON `portal.citas.propietarios.buscar` y `.mascotas`.
 * - `vinculacion-consulta` (30/min): `portal.propietarios.vinculacion.create`.
 * - `vinculacion-escritura` (10/min): `portal.propietarios.vinculaciones.store`
 *   y `portal.vinculaciones.revertir`, que comparten cupo entre sí.
 *
 * También cubre la redirección al índice al deshacer la vinculación de una
 * ficha eliminada lógicamente.
 */

use App\Models\VinculacionPropietario;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->administrador = UserFactory::new()->administrador()->create();
    $this->propietario = PropietarioFactory::new()->create(['email' => 'cliente@example.com']);
    $this->actingAs($this->administrador);
});

/**
 * Datos válidos para deshacer una vinculación.
 *
 * @return array{motivo_reversion: string, confirmacion: string}
 */
function limitadoresDatosReversion(): array
{
    return ['motivo_reversion' => 'Se vinculó la cuenta de otra persona.', 'confirmacion' => '1'];
}

it('permite vincular después de diez consultas a la pantalla de vinculación', function (): void {
    $cuenta = UserFactory::new()->conRol('Propietario')->create(['email' => 'cliente@example.com']);

    foreach (range(1, 10) as $intento) {
        $this->get(route('portal.propietarios.vinculacion.create', $this->propietario))->assertOk();
    }

    $this->post(route('portal.propietarios.vinculaciones.store', $this->propietario), [
        'user_id' => $cuenta->id,
        'metodo_verificacion' => VinculacionPropietario::METODO_CORREO_COINCIDENTE,
        'confirmacion' => '1',
    ])
        ->assertRedirect(route('portal.propietarios.show', $this->propietario))
        ->assertSessionHasNoErrors();

    expect($this->propietario->fresh()->user_id)->toBe($cuenta->id);
});

it('no bloquea la pantalla de vinculación tras agotar el cupo de la agenda', function (): void {
    $urlAgenda = route('portal.citas.propietarios.buscar', ['q' => 'Cliente']);

    foreach (range(1, 60) as $intento) {
        $this->getJson($urlAgenda)->assertOk();
    }

    $this->get(route('portal.propietarios.vinculacion.create', $this->propietario))->assertOk();
    $this->getJson($urlAgenda)->assertTooManyRequests();
});

it('bloquea con 429 la consulta 31 de la pantalla de vinculación', function (): void {
    $url = route('portal.propietarios.vinculacion.create', $this->propietario);

    foreach (range(1, 30) as $intento) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertTooManyRequests();
});

it('comparte entre vincular y deshacer el cupo de diez escrituras por minuto', function (): void {
    $vinculacion = VinculacionPropietarioFactory::new()->activa()->create();
    $urlVincular = route('portal.propietarios.vinculaciones.store', $this->propietario);
    $urlRevertir = route('portal.vinculaciones.revertir', $vinculacion);

    foreach (range(1, 5) as $intento) {
        $this->post($urlVincular)->assertRedirect();
        $this->post($urlRevertir)->assertRedirect();
    }

    $this->post($urlRevertir, limitadoresDatosReversion())->assertTooManyRequests();
    $this->post($urlVincular)->assertTooManyRequests();
});

it('redirige al índice al deshacer la vinculación de una ficha eliminada lógicamente', function (): void {
    $cuenta = UserFactory::new()->conRol('Propietario')->create();
    $this->propietario->forceFill(['user_id' => $cuenta->id])->save();
    $vinculacion = VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $this->propietario->id,
        'user_id' => $cuenta->id,
    ]);
    $this->propietario->delete();

    $this->post(route('portal.vinculaciones.revertir', $vinculacion), limitadoresDatosReversion())
        ->assertRedirect(route('portal.propietarios.index'))
        ->assertSessionHas('success', 'Se deshizo la vinculación. Los registros del propietario no cambiaron.');

    expect($vinculacion->fresh()->estado)->toBe(VinculacionPropietario::ESTADO_REVERTIDA);
    $this->assertSoftDeleted($this->propietario);
});
