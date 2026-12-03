<?php

/**
 * Nueva cita con cliente nuevo (`StoreCitaRequest`, `CitaController::store()` y
 * `RegistroCitaService::registrar()`):
 *
 * - `propietario_modo` (`existente` | `nuevo`) y `mascota_modo` (`existente` |
 *   `nueva`), ambos `existente` por defecto. Un propietario nuevo exige mascota nueva.
 * - El propietario nuevo se crea sin cuenta (`user_id` NULL) y la mascota nueva
 *   queda vinculada como principal, todo junto con la cita.
 * - Un teléfono o correo ya registrado detiene el alta hasta que se confirma.
 * - La vista `citas.create` abre el bloque de propietario nuevo con
 *   `?nuevo_cliente=1` y repinta los modos y los datos tras un error.
 *
 * La atomicidad ante rechazos de agenda la cubre `Integridad/AtomicidadRegistroCitaTest`.
 */

use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const CLIENTE_NUEVO_MASCOTA_OBLIGATORIA = 'Un propietario nuevo necesita registrar también su mascota.';

/**
 * Datos de `POST portal.citas.store` con propietario y mascota nuevos para el
 * 1 de diciembre a las 10:00.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function clienteNuevoDatos(Profesional $profesional, Servicio $servicio, array $cambios = []): array
{
    return array_replace_recursive([
        'propietario_modo' => 'nuevo',
        'propietario_nuevo' => [
            'nombre' => 'Rosa',
            'apellido' => 'Medina',
            'telefono' => '55 4321 8765',
            'email' => 'rosa.medina@example.test',
            'direccion' => 'Av. Central 45',
        ],
        'mascota_modo' => 'nueva',
        'mascota_nueva' => [
            'nombre' => 'Canela',
            'especie' => 'perro',
            'raza' => 'Beagle',
            'sexo' => 'hembra',
            'microchip' => 'CHIP-CITA-NUEVA-1',
            'esterilizado' => '1',
        ],
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id],
        'inicio' => '2026-12-01T10:00',
        'motivo' => 'Primera consulta',
    ], $cambios);
}

/**
 * Profesional y servicio de 30 minutos para agendar.
 *
 * @return array{0: Profesional, 1: Servicio}
 */
function clienteNuevoAgenda(): array
{
    return [ProfesionalFactory::new()->create(), ServicioFactory::new()->duracion(30)->create()];
}

function clienteNuevoRecepcionista(): User
{
    return UserFactory::new()->recepcionista()->create();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

describe('registro con propietario y mascota nuevos', function (): void {
    it('crea propietario sin cuenta, mascota vinculada como principal y la cita', function (string $rol): void {
        $usuario = UserFactory::new()->conRol($rol)->create();
        [$profesional, $servicio] = clienteNuevoAgenda();
        $usuariosAntes = User::query()->count();

        $this->actingAs($usuario)
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.citas.index'))
            ->assertSessionHas('success', 'La cita se agregó a la agenda.');

        $propietario = Propietario::query()->sole();
        $mascota = Mascota::query()->sole();
        $cita = Cita::query()->sole();

        expect($propietario->user_id)->toBeNull()
            ->and($propietario->nombre)->toBe('Rosa')
            ->and($propietario->telefono)->toBe('55 4321 8765')
            ->and($propietario->estado)->toBe('activo')
            ->and($mascota->nombre)->toBe('Canela')
            ->and($mascota->microchip)->toBe('CHIP-CITA-NUEVA-1')
            ->and($mascota->esterilizado)->toBeTrue()
            ->and($cita->propietario_id)->toBe($propietario->id)
            ->and($cita->mascota_id)->toBe($mascota->id)
            ->and($cita->profesional_id)->toBe($profesional->id)
            ->and($cita->creado_por)->toBe($usuario->id)
            ->and($cita->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 10:00')
            ->and($cita->servicios()->pluck('servicios.id')->all())->toBe([$servicio->id])
            ->and(User::query()->count())->toBe($usuariosAntes);

        $this->assertDatabaseCount('mascota_propietario', 1);
        $this->assertDatabaseHas('mascota_propietario', [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'es_principal' => true,
            'estado' => 'activo',
            'fecha_inicio' => '2026-11-25',
            'fecha_fin' => null,
        ]);

        expect(Auditoria::query()->orderBy('id')->get(['accion', 'entidad_id', 'user_id'])->toArray())->toBe([
            ['accion' => 'propietario_registrado', 'entidad_id' => $propietario->id, 'user_id' => $usuario->id],
            ['accion' => 'mascota_registrada', 'entidad_id' => $mascota->id, 'user_id' => $usuario->id],
        ]);
    })->with(['Recepcionista', 'Administrador']);

    it('registra al propietario nuevo sin correo electrónico', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['email' => null],
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.citas.index'));

        expect(Propietario::query()->sole()->email)->toBeNull();
        $this->assertDatabaseCount('citas', 1);
    });

    it('ignora el user_id y el estado enviados para el propietario nuevo', function (): void {
        $recepcionista = clienteNuevoRecepcionista();
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs($recepcionista)
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['user_id' => $recepcionista->id, 'estado' => 'inactivo'],
            ]))
            ->assertSessionHasNoErrors();

        $propietario = Propietario::query()->sole();

        expect($propietario->user_id)->toBeNull()
            ->and($propietario->estado)->toBe('activo');
    });
});

describe('propietario existente con mascota nueva', function (): void {
    it('registra la mascota nueva vinculada al propietario existente y la cita', function (): void {
        $propietario = PropietarioFactory::new()->create();
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), [
                'propietario_id' => $propietario->id,
                'mascota_modo' => 'nueva',
                'mascota_nueva' => ['nombre' => 'Tomillo', 'especie' => 'gato'],
                'profesional_id' => $profesional->id,
                'servicios' => [$servicio->id],
                'inicio' => '2026-12-01T10:00',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.citas.index'));

        $mascota = Mascota::query()->sole();

        expect(Propietario::query()->count())->toBe(1)
            ->and($mascota->nombre)->toBe('Tomillo')
            ->and($mascota->esterilizado)->toBeFalse()
            ->and($mascota->propietarios()->wherePivot('es_principal', true)->wherePivot('estado', 'activo')->pluck('propietarios.id')->all())
            ->toBe([$propietario->id]);

        $this->assertDatabaseHas('citas', ['propietario_id' => $propietario->id, 'mascota_id' => $mascota->id]);
        expect(Auditoria::query()->pluck('accion')->all())->toBe(['mascota_registrada']);
    });
});

describe('validación', function (): void {
    it('rechaza un propietario nuevo con una mascota existente', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        [$profesional, $servicio] = clienteNuevoAgenda();
        $datos = clienteNuevoDatos($profesional, $servicio, ['mascota_modo' => 'existente']);
        unset($datos['mascota_nueva']);
        $datos['mascota_id'] = $mascota->id;

        $this->actingAs(clienteNuevoRecepcionista())
            ->from(route('portal.citas.create'))
            ->post(route('portal.citas.store'), $datos)
            ->assertRedirect(route('portal.citas.create'))
            ->assertSessionHasErrors(['mascota_modo' => CLIENTE_NUEVO_MASCOTA_OBLIGATORIA]);

        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('rechaza un propietario nuevo sin indicar el modo de la mascota', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();
        $datos = clienteNuevoDatos($profesional, $servicio);
        unset($datos['mascota_modo']);

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), $datos)
            ->assertSessionHasErrors(['mascota_modo' => CLIENTE_NUEVO_MASCOTA_OBLIGATORIA]);

        $this->assertDatabaseCount('propietarios', 0);
    });

    it('rechaza modos desconocidos', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_modo' => 'otro',
                'mascota_modo' => 'otra',
            ]))
            ->assertSessionHasErrors([
                'propietario_modo' => 'Indica si el propietario es existente o nuevo.',
                'mascota_modo' => 'Indica si la mascota es existente o nueva.',
            ]);

        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('mascotas', 0);
    });

    it('exige el teléfono del propietario nuevo sin crear nada', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['telefono' => ''],
            ]))
            ->assertSessionHasErrors(['propietario_nuevo.telefono' => 'El teléfono es obligatorio para registrar un propietario nuevo.']);

        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('rechaza un teléfono con formato inválido en el propietario nuevo', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['telefono' => '55-ABCD-5678'],
            ]))
            ->assertSessionHasErrors('propietario_nuevo.telefono');

        $this->assertDatabaseCount('propietarios', 0);
    });

    it('rechaza un microchip ya registrado en la mascota nueva sin crear nada', function (): void {
        MascotaFactory::new()->conPropietario()->create(['microchip' => 'CHIP-CITA-NUEVA-1']);
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio))
            ->assertSessionHasErrors(['mascota_nueva.microchip' => 'Ya existe una mascota registrada con ese microchip.']);

        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('mascotas', 1);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('exige nombre y especie válida de la mascota nueva', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'mascota_nueva' => ['nombre' => '', 'especie' => 'dragón'],
            ]))
            ->assertSessionHasErrors(['mascota_nueva.nombre', 'mascota_nueva.especie']);

        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('mascotas', 0);
    });
});

describe('posibles duplicados del propietario nuevo', function (): void {
    it('detiene el registro sin crear nada cuando el teléfono coincide con otro formato', function (): void {
        $existente = PropietarioFactory::new()->create([
            'nombre' => 'Beatriz',
            'apellido' => 'Soto',
            'telefono' => '5543218765',
            'email' => 'beatriz@example.test',
        ]);
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->from(route('portal.citas.create', ['nuevo_cliente' => 1]))
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['telefono' => '(55) 4321-8765'],
            ]))
            ->assertRedirect(route('portal.citas.create', ['nuevo_cliente' => 1]))
            ->assertSessionHasErrors('posible_duplicado')
            ->assertSessionHasInput('propietario_nuevo.telefono', '(55) 4321-8765')
            ->assertSessionHasInput('mascota_nueva.nombre', 'Canela')
            ->assertSessionHas('posiblesDuplicados', [[
                'id' => $existente->id,
                'codigo' => $existente->codigo,
                'nombre_completo' => 'Beatriz Soto',
                'telefono' => '5543218765',
                'email' => 'beatriz@example.test',
                'estado' => 'activo',
                'coincide_por' => ['telefono'],
            ]]);

        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('auditoria', 0);
    });

    it('detiene el registro cuando el correo coincide sin distinguir mayúsculas', function (): void {
        PropietarioFactory::new()->create(['telefono' => '5599990000', 'email' => 'rosa.medina@example.test']);
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['email' => 'ROSA.Medina@Example.TEST'],
            ]))
            ->assertSessionHasErrors('posible_duplicado');

        expect(session('posiblesDuplicados.0.coincide_por'))->toBe(['correo']);
        $this->assertDatabaseCount('propietarios', 1);
        $this->assertDatabaseCount('citas', 0);
    });

    it('registra todo cuando se confirma que es otra persona', function (): void {
        PropietarioFactory::new()->create(['telefono' => '5543218765', 'email' => 'rosa.medina@example.test']);
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'confirmar_posible_duplicado' => '1',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.citas.index'))
            ->assertSessionMissing('posiblesDuplicados');

        $this->assertDatabaseCount('propietarios', 2);
        $this->assertDatabaseCount('mascotas', 1);
        $this->assertDatabaseCount('citas', 1);
    });

    it('no revisa duplicados cuando el propietario es existente', function (): void {
        $propietario = PropietarioFactory::new()->create(['telefono' => '5543218765']);
        $mascota = MascotaFactory::new()->conPropietario($propietario)->create();
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->post(route('portal.citas.store'), [
                'propietario_id' => $propietario->id,
                'mascota_id' => $mascota->id,
                'profesional_id' => $profesional->id,
                'servicios' => [$servicio->id],
                'inicio' => '2026-12-01T10:00',
            ])
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('posiblesDuplicados');

        $this->assertDatabaseCount('citas', 1);
    });

    it('muestra el aviso con «Usar este propietario» hacia la nueva cita', function (): void {
        $existente = PropietarioFactory::new()->create(['telefono' => '5543218765']);
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(clienteNuevoRecepcionista())
            ->from(route('portal.citas.create'))
            ->followingRedirects()
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio))
            ->assertOk()
            ->assertSee('Posible propietario duplicado')
            ->assertSee($existente->codigo)
            ->assertSee('Usar este propietario')
            ->assertSee(e(route('portal.citas.create', ['propietario_id' => $existente->id])), false)
            ->assertDontSee(route('portal.propietarios.show', $existente->id).'"', false)
            ->assertSee('name="confirmar_posible_duplicado"', false);
    });
});

describe('formulario de nueva cita', function (): void {
    it('abre el bloque de propietario nuevo con nuevo_cliente=1 y fuerza mascota nueva', function (): void {
        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->get(route('portal.citas.create', ['nuevo_cliente' => 1]))
            ->assertOk()
            ->assertSee('Datos del propietario nuevo')
            ->assertSee('Como el propietario es nuevo, registra aquí a su mascota.')
            ->assertSee('id="propietario_modo" name="propietario_modo" value="nuevo"', false)
            ->getContent();

        expect($html)->toMatch('/name="propietario_nuevo\[telefono\]"\s+form="form-cita"/')
            ->and($html)->toMatch('/<div id="buscador-propietario-bloque"[^>]*\shidden[\s>]/')
            ->and($html)->not->toMatch('/<fieldset id="bloque-propietario-nuevo"[^>]*\shidden/')
            ->and($html)->not->toMatch('/<fieldset id="bloque-mascota-nueva"[^>]*\shidden/')
            ->and($html)->toMatch('/<input[^>]*id="mascota_modo_nueva"[^>]*checked/')
            ->and($html)->toMatch('/<input[^>]*id="mascota_modo_existente"[^>]*disabled/');
    });

    it('mantiene cerrado el bloque de propietario nuevo sin el parámetro', function (): void {
        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->get(route('portal.citas.create'))
            ->assertOk()
            ->assertSee('Mascota registrada')
            ->assertSee('Registrar mascota nueva')
            ->assertSee('id="propietario_modo" name="propietario_modo" value="existente"', false)
            ->getContent();

        expect($html)->toMatch('/<fieldset id="bloque-propietario-nuevo"[^>]*\sdisabled[^>]*\shidden/')
            ->and($html)->not->toMatch('/<div id="buscador-propietario-bloque"[^>]*\shidden[\s>]/')
            ->and($html)->toMatch('/<p id="nota-mascota-obligatoria"[^>]*\shidden[\s>]/')
            ->and($html)->toMatch('/<input[^>]*id="mascota_modo_existente"[^>]*checked/');
    });

    it('marca «Registrar mascota nueva» si el propietario existente no tiene mascotas', function (): void {
        $propietario = PropietarioFactory::new()->create();

        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->get(route('portal.citas.create', ['propietario_id' => $propietario->id]))
            ->assertOk()
            ->assertSee('Este propietario no tiene mascotas activas registradas. Registra una mascota nueva.')
            ->getContent();

        expect($html)->toMatch('/<input[^>]*id="mascota_modo_nueva"[^>]*checked/')
            ->and($html)->not->toMatch('/<input[^>]*id="mascota_modo_existente"[^>]*checked/')
            ->and($html)->not->toMatch('/<fieldset id="bloque-mascota-nueva"[^>]*\shidden/');
    });

    it('marca «Mascota registrada» si el propietario existente tiene mascotas', function (): void {
        $propietario = PropietarioFactory::new()->create();
        MascotaFactory::new()->conPropietario($propietario)->create();

        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->get(route('portal.citas.create', ['propietario_id' => $propietario->id]))
            ->assertOk()
            ->getContent();

        expect($html)->toMatch('/<input[^>]*id="mascota_modo_existente"[^>]*checked/')
            ->and($html)->toMatch('/<fieldset id="bloque-mascota-nueva"[^>]*\shidden/');
    });

    it('repinta el propietario y la mascota nuevos con sus datos tras un error', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->from(route('portal.citas.create'))
            ->followingRedirects()
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio, [
                'propietario_nuevo' => ['nombre' => 'Rosa Conservada', 'telefono' => ''],
                'mascota_nueva' => ['nombre' => 'Canela Conservada'],
            ]))
            ->assertOk()
            ->assertSee('El teléfono es obligatorio para registrar un propietario nuevo.')
            ->assertSee('value="Rosa Conservada"', false)
            ->assertSee('value="rosa.medina@example.test"', false)
            ->assertSee('value="Canela Conservada"', false)
            ->assertSee('value="CHIP-CITA-NUEVA-1"', false)
            ->assertSee('id="propietario_modo" name="propietario_modo" value="nuevo"', false)
            ->getContent();

        expect($html)->not->toMatch('/<fieldset id="bloque-propietario-nuevo"[^>]*\shidden/')
            ->and($html)->not->toMatch('/<fieldset id="bloque-mascota-nueva"[^>]*\shidden/')
            ->and($html)->toMatch('/<input[^>]*id="mascota_modo_nueva"[^>]*checked/');
    });

    it('repinta la mascota nueva de un propietario existente tras un error', function (): void {
        $propietario = PropietarioFactory::new()->create();
        MascotaFactory::new()->conPropietario($propietario)->create();
        [$profesional, $servicio] = clienteNuevoAgenda();

        $html = $this->actingAs(clienteNuevoRecepcionista())
            ->from(route('portal.citas.create', ['propietario_id' => $propietario->id]))
            ->followingRedirects()
            ->post(route('portal.citas.store'), [
                'propietario_id' => $propietario->id,
                'mascota_modo' => 'nueva',
                'mascota_nueva' => ['nombre' => 'Mostaza', 'especie' => ''],
                'profesional_id' => $profesional->id,
                'servicios' => [$servicio->id],
                'inicio' => '2026-12-01T10:00',
            ])
            ->assertOk()
            ->assertSee('value="Mostaza"', false)
            ->assertSee($propietario->codigo)
            ->getContent();

        expect($html)->toMatch('/<input[^>]*id="mascota_modo_nueva"[^>]*checked/')
            ->and($html)->not->toMatch('/<fieldset id="bloque-mascota-nueva"[^>]*\shidden/')
            ->and($html)->toMatch('/<fieldset id="bloque-propietario-nuevo"[^>]*\shidden/');
    });
});

describe('permisos', function (): void {
    it('rechaza con 403 al Veterinario sin crear nada', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->actingAs(UserFactory::new()->veterinario()->create())
            ->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio))
            ->assertForbidden();

        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('mascotas', 0);
        $this->assertDatabaseCount('citas', 0);
    });

    it('redirige al invitado al inicio de sesión sin crear nada', function (): void {
        [$profesional, $servicio] = clienteNuevoAgenda();

        $this->post(route('portal.citas.store'), clienteNuevoDatos($profesional, $servicio))
            ->assertRedirect(route('login'));

        $this->get(route('portal.citas.create', ['nuevo_cliente' => 1]))
            ->assertRedirect(route('login'));

        $this->assertDatabaseCount('propietarios', 0);
        $this->assertDatabaseCount('citas', 0);
    });
});
