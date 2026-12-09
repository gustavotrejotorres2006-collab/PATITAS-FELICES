<?php

/**
 * Flujo HTTP de la fusión de propietarios y mascotas duplicados
 * (`portal.propietarios.fusion.*` y `portal.mascotas.fusion.*`): elegir el
 * duplicado, vista previa, confirmación, redirección de las fichas
 * fusionadas, 404 al editarlas y exclusión del directorio.
 */

use App\Models\User;
use App\Services\VinculacionPropietarioService;
use Database\Factories\AtencionFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Datos válidos de confirmación de la fusión.
 *
 * @return array{confirmacion: string, palabra_confirmacion: string, huella: string}
 */
function fusionHttpConfirmacion(string $huella, string $palabra = ' fusionar '): array
{
    return ['confirmacion' => '1', 'palabra_confirmacion' => $palabra, 'huella' => $huella];
}

/**
 * Abre la vista previa de la fusión y devuelve la huella que contiene.
 */
function fusionHttpHuella(TestCase $prueba, User $usuario, string $ruta, array $parametros): string
{
    $respuesta = $prueba->actingAs($usuario)->get(route($ruta, $parametros))->assertOk();

    return $respuesta->viewData('resumen')['huella'];
}

it('permite a la Recepcionista fusionar propietarios de principio a fin', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $conservado = PropietarioFactory::new()->create(['telefono' => '55 1234 5678']);
    $duplicado = PropietarioFactory::new()->conMascotas()->create(['telefono' => '+52 55 1234 5678']);

    $this->actingAs($recepcionista)
        ->get(route('portal.propietarios.fusion.create', $conservado))
        ->assertOk()
        ->assertViewHas('sugerencias', fn ($sugerencias): bool => $sugerencias->pluck('id')->all() === [$duplicado->id]);

    $huella = fusionHttpHuella($this, $recepcionista, 'portal.propietarios.fusion.preview', [$conservado, $duplicado]);

    $this->post(route('portal.propietarios.fusion.store', [$conservado, $duplicado]), fusionHttpConfirmacion($huella))
        ->assertRedirect(route('portal.propietarios.show', $conservado))
        ->assertSessionHas('success');

    expect($duplicado->fresh()->fusionado_en_id)->toBe($conservado->id)
        ->and($duplicado->fresh()->fusionado_por)->toBe($recepcionista->id);
});

it('busca manualmente candidatos excluyendo al propio propietario y a los fusionados', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $propietario = PropietarioFactory::new()->create(['nombre' => 'Ximena']);
    $candidato = PropietarioFactory::new()->create(['nombre' => 'Ximena']);
    PropietarioFactory::new()->fusionadoEn($candidato)->create(['nombre' => 'Ximena']);

    $this->actingAs($administrador)
        ->get(route('portal.propietarios.fusion.create', ['propietario' => $propietario, 'buscar' => 'Ximena']))
        ->assertOk()
        ->assertViewHas('resultados', fn ($resultados): bool => $resultados->pluck('id')->all() === [$candidato->id]);
});

it('permite al Administrador fusionar mascotas de principio a fin', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $propietario = PropietarioFactory::new()->create();
    $conservada = MascotaFactory::new()->conPropietario($propietario)->create();
    $duplicada = MascotaFactory::new()->conPropietario($propietario)->create();

    $this->actingAs($administrador)
        ->get(route('portal.mascotas.fusion.create', $conservada))
        ->assertOk()
        ->assertViewHas('candidatas', fn ($candidatas): bool => $candidatas->pluck('id')->all() === [$duplicada->id]);

    $huella = fusionHttpHuella($this, $administrador, 'portal.mascotas.fusion.preview', [$conservada, $duplicada]);

    $this->post(route('portal.mascotas.fusion.store', [$conservada, $duplicada]), fusionHttpConfirmacion($huella, 'FUSIONAR'))
        ->assertRedirect(route('portal.mascotas.show', $conservada))
        ->assertSessionHas('success');

    expect($duplicada->fresh()->fusionado_en_id)->toBe($conservada->id);
});

it('impide a la Recepcionista fusionar propietarios si el conservado tiene cuenta de cliente', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $cuenta = UserFactory::new()->conRol('Propietario')->create();
    $conservado = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
    $duplicado = PropietarioFactory::new()->conMascotas()->create();
    $mensaje = 'Esta fusión afecta a una cuenta de cliente vinculada; debe realizarla un Administrador';

    $respuesta = $this->actingAs($recepcionista)
        ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
        ->assertOk()
        ->assertViewHas('puedeFusionar', false)
        ->assertSee($mensaje);

    $this->post(route('portal.propietarios.fusion.store', [$conservado, $duplicado]), fusionHttpConfirmacion($respuesta->viewData('resumen')['huella']))
        ->assertRedirect(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
        ->assertSessionHasErrors(['duplicado' => $mensaje]);

    expect($duplicado->fresh()->estaFusionado())->toBeFalse();
});

it('impide a la Recepcionista fusionar mascotas de un propietario con cuenta de cliente', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $propietario = PropietarioFactory::new()->create(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id]);
    $conservada = MascotaFactory::new()->conPropietario($propietario)->create();
    $duplicada = MascotaFactory::new()->conPropietario($propietario, false)->create();
    $huella = fusionHttpHuella($this, $recepcionista, 'portal.mascotas.fusion.preview', [$conservada, $duplicada]);

    $this->post(route('portal.mascotas.fusion.store', [$conservada, $duplicada]), fusionHttpConfirmacion($huella, 'FUSIONAR'))
        ->assertRedirect(route('portal.mascotas.fusion.preview', [$conservada, $duplicada]))
        ->assertSessionHasErrors(['duplicado' => 'Esta fusión afecta a una cuenta de cliente vinculada; debe realizarla un Administrador']);

    expect($duplicada->fresh()->estaFusionada())->toBeFalse();
});

it('avisa en la vista previa de mascotas que la fusión con cuenta de cliente requiere un Administrador', function (): void {
    $propietario = PropietarioFactory::new()->create(['user_id' => UserFactory::new()->conRol('Propietario')->create()->id]);
    $conservada = MascotaFactory::new()->conPropietario($propietario)->create();
    $duplicada = MascotaFactory::new()->conPropietario($propietario, false)->create();
    $ruta = route('portal.mascotas.fusion.preview', [$conservada, $duplicada]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get($ruta)
        ->assertOk()
        ->assertViewHas('puedeFusionar', false)
        ->assertSee(VinculacionPropietarioService::MENSAJE_FUSION_REQUIERE_ADMINISTRADOR)
        ->assertSee('<button type="submit" disabled', false);

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get($ruta)
        ->assertOk()
        ->assertViewHas('puedeFusionar', true)
        ->assertDontSee(VinculacionPropietarioService::MENSAJE_FUSION_REQUIERE_ADMINISTRADOR);
});

it('exige la confirmación y la palabra FUSIONAR', function (array $datos, string $campo): void {
    $administrador = UserFactory::new()->administrador()->create();
    $conservado = PropietarioFactory::new()->create();
    $duplicado = PropietarioFactory::new()->create();
    $huella = fusionHttpHuella($this, $administrador, 'portal.propietarios.fusion.preview', [$conservado, $duplicado]);

    $this->post(route('portal.propietarios.fusion.store', [$conservado, $duplicado]), [...fusionHttpConfirmacion($huella), ...$datos])
        ->assertSessionHasErrors($campo);

    expect($duplicado->fresh()->estaFusionado())->toBeFalse();
})->with([
    'sin casilla' => [['confirmacion' => null], 'confirmacion'],
    'sin palabra' => [['palabra_confirmacion' => ''], 'palabra_confirmacion'],
    'palabra incorrecta' => [['palabra_confirmacion' => 'FUSION'], 'palabra_confirmacion'],
    'huella inválida' => [['huella' => 'abc'], 'huella'],
]);

it('regresa a la vista previa con el mensaje si la huella quedó obsoleta', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $conservado = PropietarioFactory::new()->create();
    $duplicado = PropietarioFactory::new()->create();

    $this->actingAs($administrador)
        ->post(route('portal.propietarios.fusion.store', [$conservado, $duplicado]), fusionHttpConfirmacion(str_repeat('a', 40)))
        ->assertRedirect(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
        ->assertSessionHasErrors(['huella' => 'Los datos cambiaron desde la vista previa; revísala de nuevo.']);
});

it('redirige la ficha de un registro fusionado a la del conservado', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $propietario = PropietarioFactory::new()->create();
    $propietarioFusionado = PropietarioFactory::new()->fusionadoEn($propietario)->create();
    $mascota = MascotaFactory::new()->create();
    $mascotaFusionada = MascotaFactory::new()->fusionadaEn($mascota)->create();

    $this->actingAs($recepcionista)
        ->get(route('portal.propietarios.show', $propietarioFusionado))
        ->assertRedirect(route('portal.propietarios.show', $propietario))
        ->assertSessionHas('success', "Este registro se fusionó en {$propietario->codigo} · {$propietario->nombre} {$propietario->apellido}.");

    $this->get(route('portal.mascotas.show', $mascotaFusionada))
        ->assertRedirect(route('portal.mascotas.show', $mascota))
        ->assertSessionHas('success', "Este registro se fusionó en {$mascota->codigo} · {$mascota->nombre}.");
});

it('pasa los posibles duplicados a la ficha del propietario', function (): void {
    $propietario = PropietarioFactory::new()->create(['email' => 'mismo@example.com']);
    $duplicado = PropietarioFactory::new()->create(['email' => 'MISMO@example.com']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.propietarios.show', $propietario))
        ->assertOk()
        ->assertViewHas('puedeFusionar', true)
        ->assertViewHas('posiblesDuplicados', fn ($duplicados): bool => $duplicados->pluck('id')->all() === [$duplicado->id]);
});

it('responde 404 al editar un registro fusionado', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $propietarioFusionado = PropietarioFactory::new()->fusionadoEn(PropietarioFactory::new()->create())->create();
    $mascotaFusionada = MascotaFactory::new()->fusionadaEn(MascotaFactory::new()->create())->create();

    $this->actingAs($administrador)->get(route('portal.propietarios.edit', $propietarioFusionado))->assertNotFound();
    $this->get(route('portal.mascotas.edit', $mascotaFusionada))->assertNotFound();
    $this->get(route('portal.propietarios.fusion.create', $propietarioFusionado))->assertNotFound();
});

it('no lista los registros fusionados en los directorios', function (): void {
    $propietario = PropietarioFactory::new()->create(['nombre' => 'Conservado']);
    PropietarioFactory::new()->fusionadoEn($propietario)->create(['nombre' => 'Absorbido']);
    $mascota = MascotaFactory::new()->create(['nombre' => 'Firulais']);
    MascotaFactory::new()->fusionadaEn($mascota)->create(['nombre' => 'Duplicadito']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.propietarios.index'))
        ->assertOk()
        ->assertViewHas('propietarios', fn ($propietarios): bool => $propietarios->pluck('id')->all() === [$propietario->id]);

    $this->get(route('portal.mascotas.index'))
        ->assertOk()
        ->assertViewHas('mascotas', fn ($mascotas): bool => $mascotas->pluck('id')->all() === [$mascota->id]);
});

it('no muestra contenido clínico en la vista previa de la fusión de mascotas a la Recepcionista', function (): void {
    $propietario = PropietarioFactory::new()->create();
    $conservada = MascotaFactory::new()->conPropietario($propietario)->create();
    $duplicada = MascotaFactory::new()->conPropietario($propietario)->create();
    $duplicada->alergias()->create(['sustancia' => 'Penicilina', 'reaccion' => 'Urticaria generalizada', 'activa' => true]);
    AtencionFactory::new()->sinCita()->conDiagnostico('Otitis externa bilateral')->create(['mascota_id' => $duplicada->id, 'propietario_id' => $propietario->id]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.mascotas.fusion.preview', [$conservada, $duplicada]))
        ->assertOk()
        ->assertSee($duplicada->codigo)
        ->assertDontSee('Penicilina')
        ->assertDontSee('Urticaria generalizada')
        ->assertDontSee('Otitis externa bilateral');
});

it('impide fusionar al Veterinario', function (): void {
    $conservado = PropietarioFactory::new()->create();
    $duplicado = PropietarioFactory::new()->create();

    $this->actingAs(UserFactory::new()->veterinario()->create())
        ->get(route('portal.propietarios.fusion.preview', [$conservado, $duplicado]))
        ->assertForbidden();

    expect($duplicado->fresh()->estaFusionado())->toBeFalse();
});
