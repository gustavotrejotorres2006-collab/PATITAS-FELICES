<?php

/**
 * Atomicidad de `RegistroCitaService::registrar()`: el alta del propietario
 * nuevo, de la mascota nueva, de su vínculo principal, de sus auditorías y de la
 * cita ocurre en una sola transacción. Si la agenda rechaza la cita (horario
 * ocupado, fuera de jornada, bloqueo, cirugía) o un servicio ya no existe, no
 * debe quedar ninguna fila huérfana.
 *
 * Fecha de referencia: 2026-12-01 es martes.
 */

use App\Models\Profesional;
use App\Models\Servicio;
use App\Services\RegistroCitaService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Número de filas de cada tabla que toca el registro de una cita.
 *
 * @return array<string, int>
 */
function atomicidadCitaConteos(): array
{
    return collect(['users', 'propietarios', 'mascotas', 'mascota_propietario', 'auditoria', 'citas', 'cita_servicios'])
        ->mapWithKeys(fn (string $tabla): array => [$tabla => DB::table($tabla)->count()])
        ->all();
}

/**
 * Datos de `POST portal.citas.store` con propietario y mascota nuevos.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function atomicidadCitaDatos(Profesional $profesional, Servicio $servicio, array $cambios = []): array
{
    return array_replace_recursive([
        'propietario_modo' => 'nuevo',
        'propietario_nuevo' => ['nombre' => 'Elena', 'telefono' => '55 7777 1212'],
        'mascota_modo' => 'nueva',
        'mascota_nueva' => ['nombre' => 'Nube', 'especie' => 'gato', 'microchip' => 'CHIP-ATOMICO-1'],
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id],
        'inicio' => '2026-12-01T10:00',
    ], $cambios);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

it('no deja propietario, mascota, vínculo ni auditoría si la agenda rechaza la cita', function (Closure $escenario, string $campo, string $mensaje): void {
    [$profesional, $servicio, $inicio] = $escenario();
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $antes = atomicidadCitaConteos();

    $this->actingAs($recepcionista)
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), atomicidadCitaDatos($profesional, $servicio, ['inicio' => $inicio]))
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors([$campo => $mensaje])
        ->assertSessionHasInput('propietario_nuevo.nombre', 'Elena')
        ->assertSessionHasInput('mascota_nueva.nombre', 'Nube');

    expect(atomicidadCitaConteos())->toBe($antes);
    $this->assertDatabaseMissing('propietarios', ['telefono' => '55 7777 1212']);
    $this->assertDatabaseMissing('mascotas', ['microchip' => 'CHIP-ATOMICO-1']);
})->with([
    'horario del profesional ocupado' => [
        function (): array {
            $profesional = ProfesionalFactory::new()->veterinario()->create();
            CitaFactory::new()->create([
                'profesional_id' => $profesional->id,
                'inicio' => CarbonImmutable::parse('2026-12-01 10:00'),
            ]);

            return [$profesional, ServicioFactory::new()->duracion(30)->create(), '2026-12-01T10:00'];
        },
        'inicio',
        'El profesional necesita más tiempo de separación respecto a otra cita.',
    ],
    'fuera de la jornada' => [
        fn (): array => [
            ProfesionalFactory::new()->veterinario()->conHorario([2], '08:00', '14:00')->create(),
            ServicioFactory::new()->duracion(30)->create(),
            '2026-12-01T15:00',
        ],
        'inicio',
        'El horario solicitado está fuera de la jornada del profesional.',
    ],
    'agenda bloqueada' => [
        fn (): array => [
            ProfesionalFactory::new()->veterinario()
                ->conBloqueo(CarbonImmutable::parse('2026-12-01 09:30'), CarbonImmutable::parse('2026-12-01 11:00'))
                ->create(),
            ServicioFactory::new()->duracion(30)->create(),
            '2026-12-01T10:00',
        ],
        'inicio',
        'La agenda del profesional está bloqueada en ese horario.',
    ],
    'servicio quirúrgico' => [
        fn (): array => [
            ProfesionalFactory::new()->veterinario()->create(),
            ServicioFactory::new()->cirugia()->create(),
            '2026-12-01T10:00',
        ],
        'servicios',
        'Los procedimientos quirúrgicos deben programarse desde el módulo de quirófano para registrar el consentimiento y reservar el espacio.',
    ],
]);

it('no deja la mascota nueva ni su vínculo de un propietario existente si la agenda rechaza la cita', function (): void {
    $propietario = PropietarioFactory::new()->create();
    $profesional = ProfesionalFactory::new()->veterinario()
        ->conBloqueo(CarbonImmutable::parse('2026-12-01 09:30'), CarbonImmutable::parse('2026-12-01 11:00'))
        ->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $antes = atomicidadCitaConteos();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->post(route('portal.citas.store'), [
            'propietario_id' => $propietario->id,
            'mascota_modo' => 'nueva',
            'mascota_nueva' => ['nombre' => 'Nube', 'especie' => 'gato'],
            'profesional_id' => $profesional->id,
            'servicios' => [$servicio->id],
            'inicio' => '2026-12-01T10:00',
        ])
        ->assertSessionHasErrors(['inicio' => 'La agenda del profesional está bloqueada en ese horario.']);

    expect(atomicidadCitaConteos())->toBe([...$antes, 'users' => $antes['users'] + 1])
        ->and($propietario->mascotas()->count())->toBe(0);
});

it('revierte el alta completa si un servicio dejó de existir al registrar', function (): void {
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $usuario = UserFactory::new()->recepcionista()->create();
    $antes = atomicidadCitaConteos();

    $registro = fn () => app(RegistroCitaService::class)->registrar([
        'propietario_modo' => 'nuevo',
        'propietario_nuevo' => ['nombre' => 'Elena', 'telefono' => '55 7777 1212'],
        'mascota_modo' => 'nueva',
        'mascota_nueva' => ['nombre' => 'Nube', 'especie' => 'gato', 'esterilizado' => false],
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id, 999_999],
        'inicio' => CarbonImmutable::parse('2026-12-01 10:00'),
        'urgente' => false,
        'motivo' => null,
        'observaciones' => null,
    ], $usuario->id);

    expect($registro)->toThrow(ValidationException::class, 'Uno o más servicios ya no están disponibles.')
        ->and(atomicidadCitaConteos())->toBe($antes);
});

it('rechaza por validación un servicio inexistente sin crear nada', function (): void {
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $antes = atomicidadCitaConteos();

    $this->actingAs($recepcionista)
        ->post(route('portal.citas.store'), atomicidadCitaDatos($profesional, $servicio, ['servicios' => [999_999]]))
        ->assertSessionHasErrors('servicios.0');

    expect(atomicidadCitaConteos())->toBe($antes);
});
