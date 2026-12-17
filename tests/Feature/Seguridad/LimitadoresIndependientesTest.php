<?php

/**
 * Limitadores de peticiones con nombre del portal (`AppServiceProvider`).
 *
 * Cada grupo de rutas lleva su propio contador por usuario:
 * - `agenda-clientes` (60/min): JSON `portal.citas.propietarios.buscar` y `.mascotas`.
 * - `agenda-horarios` (30/min): JSON `portal.citas.horarios-disponibles`.
 * - `vinculacion-consulta` (30/min): `portal.propietarios.vinculacion.create`.
 * - `vinculacion-escritura` (10/min): `portal.propietarios.vinculaciones.store`
 *   y `portal.vinculaciones.revertir`, que comparten cupo entre sí.
 * - `fusion-consulta` (30/min): elección del duplicado y vista previa de la
 *   fusión de propietarios y de mascotas.
 * - `fusion-escritura` (5/min): `portal.propietarios.fusion.store` y
 *   `portal.mascotas.fusion.store`, que comparten cupo entre sí.
 *
 * También cubre la redirección al índice al deshacer la vinculación de una
 * ficha eliminada lógicamente.
 */

use App\Models\VinculacionPropietario;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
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

/**
 * URL válida de la consulta de horarios disponibles para mañana.
 */
function limitadoresUrlHorarios(): string
{
    return route('portal.citas.horarios-disponibles', [
        'profesional_id' => ProfesionalFactory::new()->create()->id,
        'fecha' => today()->addDay()->format('Y-m-d'),
        'servicios' => [ServicioFactory::new()->create()->id],
    ]);
}

it('bloquea con 429 la consulta 31 de horarios disponibles sin consumir el cupo de la agenda de clientes', function (): void {
    $urlHorarios = limitadoresUrlHorarios();

    foreach (range(1, 30) as $intento) {
        $this->getJson($urlHorarios)->assertOk();
    }

    $this->getJson($urlHorarios)->assertTooManyRequests();
    $this->getJson(route('portal.citas.propietarios.buscar', ['q' => 'Cliente']))->assertOk();
});

it('no bloquea la consulta de horarios tras agotar el cupo de la agenda de clientes', function (): void {
    $urlAgenda = route('portal.citas.propietarios.buscar', ['q' => 'Cliente']);

    foreach (range(1, 60) as $intento) {
        $this->getJson($urlAgenda)->assertOk();
    }

    $this->getJson($urlAgenda)->assertTooManyRequests();
    $this->getJson(limitadoresUrlHorarios())->assertOk();
});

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

it('bloquea con 429 la sexta fusión del minuto en ambas rutas sin consumir el cupo de consulta', function (): void {
    $this->freezeTime();
    $duplicado = PropietarioFactory::new()->create();
    $propietarioMascotas = PropietarioFactory::new()->create();
    $conservada = MascotaFactory::new()->conPropietario($propietarioMascotas)->create();
    $duplicada = MascotaFactory::new()->conPropietario($propietarioMascotas)->create();
    $urlPropietarios = route('portal.propietarios.fusion.store', [$this->propietario, $duplicado]);
    $urlMascotas = route('portal.mascotas.fusion.store', [$conservada, $duplicada]);

    foreach (range(1, 3) as $intento) {
        $this->post($urlPropietarios)->assertRedirect()->assertSessionHasErrors('huella');
    }

    foreach (range(1, 2) as $intento) {
        $this->post($urlMascotas)->assertRedirect()->assertSessionHasErrors('huella');
    }

    $this->post($urlPropietarios)->assertTooManyRequests();
    $this->post($urlMascotas)->assertTooManyRequests();
    $this->get(route('portal.propietarios.fusion.preview', [$this->propietario, $duplicado]))->assertOk();
    expect($duplicado->fresh()->fusionado_en_id)->toBeNull()
        ->and($duplicada->fresh()->fusionado_en_id)->toBeNull();
});

it('lleva un cupo de fusión por usuario', function (): void {
    $this->freezeTime();
    $url = route('portal.propietarios.fusion.store', [$this->propietario, PropietarioFactory::new()->create()]);

    foreach (range(1, 5) as $intento) {
        $this->post($url)->assertRedirect();
    }

    $this->post($url)->assertTooManyRequests();
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->post($url)
        ->assertRedirect()
        ->assertSessionHasErrors('huella');
});

it('bloquea con 429 la consulta 31 de las pantallas de fusión', function (): void {
    $this->freezeTime();
    $url = route('portal.propietarios.fusion.create', $this->propietario);

    foreach (range(1, 30) as $intento) {
        $this->get($url)->assertOk();
    }

    $this->get($url)->assertTooManyRequests();
    $this->get(route('portal.mascotas.fusion.create', MascotaFactory::new()->conPropietario()->create()))->assertTooManyRequests();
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
