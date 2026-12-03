<?php

/**
 * Flujo guiado de nueva cita (propietario → mascota) en `CitaController::create()`
 * y `CitaController::store()`:
 *
 * - El formulario solo carga el propietario seleccionado (por `old()` o por
 *   `?propietario_id=`, siempre activo), sus mascotas activas con vínculo activo y,
 *   con `?buscar_propietario=` de al menos 2 caracteres, hasta 20 propietarios activos.
 * - `store` guarda `observaciones` y `CitaService::schedule()` rechaza una mascota
 *   que no esté vinculada (vínculo y propietario activos) al propietario indicado.
 *
 * Los permisos por rol de estas rutas los cubre `Autorizacion/MatrizRolesTest`.
 */

use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const FLUJO_CITA_NO_VINCULADO = 'El propietario seleccionado no está vinculado a esta mascota.';

/**
 * Datos válidos de `POST portal.citas.store` para el 1 de diciembre a las 10:00.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function flujoCitaDatos(Propietario $propietario, Mascota $mascota, Profesional $profesional, Servicio $servicio, array $cambios = []): array
{
    return array_merge([
        'propietario_id' => $propietario->id,
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id],
        'inicio' => '2026-12-01T10:00',
        'motivo' => 'Revisión de vacunas',
        'observaciones' => 'Llega con correa roja; es nervioso con otros perros.',
    ], $cambios);
}

/**
 * Propietario activo con una mascota activa vinculada, más el profesional y el
 * servicio necesarios para agendar.
 *
 * @return array{0: Propietario, 1: Mascota, 2: Profesional, 3: Servicio}
 */
function flujoCitaEscenario(): array
{
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'Firulais']);

    return [
        $propietario,
        $mascota,
        ProfesionalFactory::new()->create(),
        ServicioFactory::new()->duracion(30)->create(),
    ];
}

/**
 * Indica si el `<select name="mascota_id">` del HTML está deshabilitado.
 */
function flujoCitaSelectMascotaDeshabilitado(string $html): bool
{
    preg_match('/<select\b[^>]*\bname="mascota_id"[^>]*>/s', $html, $select);

    expect($select)->not->toBeEmpty();

    return preg_match('/\sdisabled(\s|>|=)/', $select[0]) === 1;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

it('registra la cita de un propietario registrado con sus observaciones', function (string $rol): void {
    $usuario = UserFactory::new()->conRol($rol)->create();
    [$propietario, $mascota, $profesional, $servicio] = flujoCitaEscenario();

    $this->actingAs($usuario)
        ->post(route('portal.citas.store'), flujoCitaDatos($propietario, $mascota, $profesional, $servicio))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseCount('citas', 1);
    $this->assertDatabaseHas('citas', [
        'propietario_id' => $propietario->id,
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
        'inicio' => '2026-12-01 10:00:00',
        'estado' => 'pendiente',
        'motivo' => 'Revisión de vacunas',
        'observaciones' => 'Llega con correa roja; es nervioso con otros perros.',
        'creado_por' => $usuario->id,
    ]);
})->with(['Recepcionista', 'Administrador']);

it('registra la cita sin observaciones', function (): void {
    [$propietario, $mascota, $profesional, $servicio] = flujoCitaEscenario();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->post(route('portal.citas.store'), flujoCitaDatos($propietario, $mascota, $profesional, $servicio, [
            'observaciones' => null,
        ]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'));

    $this->assertDatabaseHas('citas', ['mascota_id' => $mascota->id, 'observaciones' => null]);
});

it('limita las observaciones a 2000 caracteres', function (int $longitud, bool $aceptada): void {
    [$propietario, $mascota, $profesional, $servicio] = flujoCitaEscenario();

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), flujoCitaDatos($propietario, $mascota, $profesional, $servicio, [
            'observaciones' => str_repeat('a', $longitud),
        ]));

    if ($aceptada) {
        $respuesta->assertSessionHasNoErrors()->assertRedirect(route('portal.citas.index'));
        $this->assertDatabaseHas('citas', ['observaciones' => str_repeat('a', 2000)]);
    } else {
        $respuesta->assertSessionHasErrors('observaciones')->assertRedirect(route('portal.citas.create'));
        $this->assertDatabaseCount('citas', 0);
    }
})->with([
    'exactamente 2000' => [2000, true],
    '2001' => [2001, false],
]);

it('muestra solo las mascotas activas vinculadas al propietario seleccionado', function (): void {
    [$propietario, $mascota] = flujoCitaEscenario();
    MascotaFactory::new()->inactivo()->conPropietario($propietario)->create(['nombre' => 'MascotaInactiva']);
    MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'MascotaEliminada'])->delete();
    MascotaFactory::new()->conVinculoInactivo($propietario)->create(['nombre' => 'MascotaVinculoInactivo']);
    MascotaFactory::new()->conPropietario(PropietarioFactory::new()->create())->create(['nombre' => 'MascotaDeOtro']);

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['propietario_id' => $propietario->id]))
        ->assertOk()
        ->assertViewHas('propietarioSeleccionado', fn (?Propietario $seleccionado): bool => $seleccionado?->is($propietario) === true)
        ->assertViewHas('mascotasDelPropietario', fn (Collection $mascotas): bool => $mascotas->modelKeys() === [$mascota->id])
        ->assertSee('Propietario seleccionado')
        ->assertSee('Cambiar propietario')
        ->assertSee($propietario->codigo)
        ->assertSee('<option value="'.$mascota->id.'"', false)
        ->assertDontSee('MascotaInactiva')
        ->assertDontSee('MascotaEliminada')
        ->assertDontSee('MascotaVinculoInactivo')
        ->assertDontSee('MascotaDeOtro');

    expect(flujoCitaSelectMascotaDeshabilitado($respuesta->getContent()))->toBeFalse();
});

it('deshabilita la mascota mientras no haya un propietario activo seleccionado', function (Closure $consulta): void {
    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', $consulta()))
        ->assertOk()
        ->assertViewHas('propietarioSeleccionado', null)
        ->assertViewHas('mascotasDelPropietario', fn (Collection $mascotas): bool => $mascotas->isEmpty())
        ->assertSee('Selecciona primero un propietario')
        ->assertDontSee('MascotaDeInactivo');

    expect(flujoCitaSelectMascotaDeshabilitado($respuesta->getContent()))->toBeTrue();
})->with([
    'sin propietario' => [fn (): array => []],
    'propietario inactivo' => [fn (): array => ['propietario_id' => MascotaFactory::new()
        ->conPropietario(PropietarioFactory::new()->inactivo()->create())
        ->create(['nombre' => 'MascotaDeInactivo'])
        ->propietarios()
        ->value('propietarios.id')]],
    'propietario inexistente' => [fn (): array => ['propietario_id' => 999_999]],
]);

it('avisa cuando el propietario seleccionado no tiene mascotas activas', function (): void {
    $propietario = PropietarioFactory::new()->create();
    MascotaFactory::new()->inactivo()->conPropietario($propietario)->create();

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['propietario_id' => $propietario->id]))
        ->assertOk()
        ->assertSee('Este propietario no tiene mascotas activas registradas.');

    expect(flujoCitaSelectMascotaDeshabilitado($respuesta->getContent()))->toBeTrue();
});

it('rechaza en el backend una mascota no vinculada al propietario sin crear la cita', function (Closure $mascotaAjena): void {
    [$propietario, , $profesional, $servicio] = flujoCitaEscenario();
    $mascota = $mascotaAjena($propietario);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), flujoCitaDatos($propietario, $mascota, $profesional, $servicio))
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors(['propietario_id' => FLUJO_CITA_NO_VINCULADO]);

    $this->assertDatabaseCount('citas', 0);
})->with([
    'mascota de otro propietario' => [fn (Propietario $propietario): Mascota => MascotaFactory::new()
        ->conPropietario(PropietarioFactory::new()->create())
        ->create()],
    'vínculo inactivo con el propietario' => [fn (Propietario $propietario): Mascota => MascotaFactory::new()
        ->conVinculoInactivo($propietario)
        ->create()],
]);

it('rechaza en CitaService::schedule un vínculo o un propietario inactivos', function (Closure $preparar): void {
    [$propietario, $mascota] = $preparar();
    $profesional = ProfesionalFactory::new()->create();
    $errores = [];

    try {
        app(CitaService::class)->schedule(
            $mascota,
            $propietario,
            $profesional,
            new Collection([ServicioFactory::new()->duracion(30)->create()]),
            CarbonImmutable::parse('2026-12-01 10:00'),
            false,
            null,
            UserFactory::new()->recepcionista()->create()->id,
            'Observación',
        );
    } catch (ValidationException $excepcion) {
        $errores = $excepcion->errors();
    }

    expect($errores)->toBe(['propietario_id' => [FLUJO_CITA_NO_VINCULADO]]);
    $this->assertDatabaseCount('citas', 0);
})->with([
    'vínculo inactivo' => [function (): array {
        $propietario = PropietarioFactory::new()->create();

        return [$propietario, MascotaFactory::new()->conVinculoInactivo($propietario)->create()];
    }],
    'propietario inactivo con vínculo activo' => [function (): array {
        $propietario = PropietarioFactory::new()->inactivo()->create();

        return [$propietario, MascotaFactory::new()->conPropietario($propietario)->create()];
    }],
]);

it('conserva el propietario, sus mascotas y los textos capturados tras un error de validación', function (): void {
    [$propietario, $mascota, $profesional, $servicio] = flujoCitaEscenario();

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->followingRedirects()
        ->post(route('portal.citas.store'), flujoCitaDatos($propietario, $mascota, $profesional, $servicio, [
            'inicio' => '2026-11-24T10:00',
            'motivo' => 'Motivo conservado',
            'observaciones' => 'Observación conservada',
        ]))
        ->assertOk()
        ->assertViewHas('propietarioSeleccionado', fn (?Propietario $seleccionado): bool => $seleccionado?->is($propietario) === true)
        ->assertViewHas('mascotasDelPropietario', fn (Collection $mascotas): bool => $mascotas->modelKeys() === [$mascota->id])
        ->assertSee('Propietario seleccionado')
        ->assertSee('Motivo conservado')
        ->assertSee('Observación conservada')
        ->assertSee('La fecha y hora de la cita deben ser actuales o futuras.');

    $html = $respuesta->getContent();

    expect(preg_match('/<option value="'.$mascota->id.'"\s+selected/', $html))->toBe(1)
        ->and(preg_match('/<input\b[^>]*\bname="inicio"[^>]*aria-invalid="true"/', $html))->toBe(1)
        ->and(flujoCitaSelectMascotaDeshabilitado($html))->toBeFalse();
    $this->assertDatabaseCount('citas', 0);
});

it('lista solo los propietarios activos que coinciden con la búsqueda', function (): void {
    $activo = PropietarioFactory::new()->create(['nombre' => 'Coincidente', 'apellido' => 'ApellidoActivo']);
    PropietarioFactory::new()->inactivo()->create(['nombre' => 'Coincidente', 'apellido' => 'ApellidoInactivo']);
    PropietarioFactory::new()->create(['nombre' => 'Ajeno', 'apellido' => 'ApellidoAjeno']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'Coincid']))
        ->assertOk()
        ->assertViewHas('busquedaPropietario', 'Coincid')
        ->assertViewHas('coincidenciasPropietario', fn (Collection $propietarios): bool => $propietarios->modelKeys() === [$activo->id])
        ->assertSee('ApellidoActivo')
        ->assertDontSee('ApellidoInactivo')
        ->assertDontSee('ApellidoAjeno');
});

it('limita a 20 las coincidencias de la búsqueda', function (): void {
    PropietarioFactory::new()->count(21)->create(['nombre' => 'Coincidente']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'Coincid']))
        ->assertOk()
        ->assertViewHas('coincidenciasPropietario', fn (Collection $propietarios): bool => $propietarios->count() === 20);
});

it('enlaza cada coincidencia con el formulario del propietario', function (): void {
    $propietario = PropietarioFactory::new()->create(['nombre' => 'Rosaura', 'apellido' => 'Quintana']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'Rosaura']))
        ->assertOk()
        ->assertSee('href="'.e(route('portal.citas.create', ['propietario_id' => $propietario->id])).'"', false)
        ->assertSee('Seleccionar');
});

it('no busca con menos de 2 caracteres y lo indica', function (): void {
    PropietarioFactory::new()->create(['nombre' => 'Ana']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'A']))
        ->assertOk()
        ->assertViewHas('coincidenciasPropietario', fn (Collection $propietarios): bool => $propietarios->isEmpty())
        ->assertSee('Escribe al menos 2 caracteres para buscar.');
});

it('indica cuando la búsqueda no encuentra propietarios activos', function (): void {
    PropietarioFactory::new()->inactivo()->create(['nombre' => 'Eustaquio']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'Eustaquio']))
        ->assertOk()
        ->assertSee('No se encontraron propietarios activos que coincidan con «Eustaquio».');
});

it('limita la búsqueda del formulario a 100 caracteres', function (int $longitud, bool $aceptada): void {
    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.index'))
        ->get(route('portal.citas.create', ['buscar_propietario' => str_repeat('a', $longitud)]));

    if ($aceptada) {
        $respuesta->assertOk();
    } else {
        $respuesta->assertRedirect(route('portal.citas.index'))->assertSessionHasErrors('buscar_propietario');
    }
})->with([
    'exactamente 100' => [100, true],
    '101' => [101, false],
]);

it('escapa en el HTML el nombre del propietario encontrado', function (): void {
    PropietarioFactory::new()->create(['nombre' => '<script>alert(1)</script>', 'apellido' => 'Intruso']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->get(route('portal.citas.create', ['buscar_propietario' => 'Intruso']))
        ->assertOk()
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; Intruso', false)
        ->assertDontSee('<script>alert(1)</script>', false);
});

it('rechaza el segundo envío idéntico de la misma cita', function (): void {
    [$propietario, $mascota, $profesional, $servicio] = flujoCitaEscenario();
    $datos = flujoCitaDatos($propietario, $mascota, $profesional, $servicio);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->post(route('portal.citas.store'), $datos)
        ->assertRedirect(route('portal.citas.index'));

    $this->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), $datos)
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors('inicio');

    $this->assertDatabaseCount('citas', 1);
});
