<?php

/**
 * Solapamiento de citas de una misma mascota (R4): `CitaService::schedule()` rechaza
 * una cita que se cruza estrictamente con otra cita no cancelada de la mascota,
 * aunque sea con otro profesional. El error se reporta en `mascota_id` y solo se
 * evalúa después de las reglas de agenda del profesional (error en `inicio`).
 */

use App\Models\Cita;
use App\Models\Mascota;
use App\Models\Profesional;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const SOLAPAMIENTO_MASCOTA = 'La mascota ya tiene una cita que se cruza con ese horario.';

/**
 * Agenda con `CitaService::schedule()` una cita de 30 minutos para la mascota y el profesional.
 */
function solapamientoProgramar(Mascota $mascota, Profesional $profesional, string $inicio): Cita
{
    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection([ServicioFactory::new()->duracion(30)->create()]),
        CarbonImmutable::parse($inicio),
        false,
        null,
        $profesional->user_id,
    );
}

/**
 * Ejecuta la acción y devuelve los errores de validación que lanza (vacío si no lanza).
 *
 * @return array<string, list<string>>
 */
function solapamientoErrores(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

/**
 * Crea una mascota con propietario y una cita suya de 10:00 a 10:30 del 1 de diciembre.
 *
 * @return array{0: Mascota, 1: Cita}
 */
function solapamientoMascotaConCita(?CitaFactory $factory = null): array
{
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $cita = ($factory ?? CitaFactory::new())
        ->programadaPara(CarbonImmutable::parse('2026-12-01 10:00'))
        ->create(['mascota_id' => $mascota->id]);

    return [$mascota, $cita];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

it('rechaza una cita de la misma mascota con otro profesional que se cruza en horario', function (string $inicio): void {
    [$mascota, $existente] = solapamientoMascotaConCita();
    $otroProfesional = ProfesionalFactory::new()->veterinario()->create();

    expect(solapamientoErrores(fn () => solapamientoProgramar($mascota, $otroProfesional, $inicio)))
        ->toBe(['mascota_id' => [SOLAPAMIENTO_MASCOTA]])
        ->and($otroProfesional->id)->not->toBe($existente->profesional_id);
    $this->assertDatabaseCount('citas', 1);
})->with([
    'inicia dentro de la cita existente' => ['2026-12-01 10:15'],
    'termina dentro de la cita existente' => ['2026-12-01 09:45'],
    'mismo horario' => ['2026-12-01 10:00'],
]);

it('acepta una cita de la misma mascota que solo toca el borde de la existente', function (string $inicio): void {
    [$mascota] = solapamientoMascotaConCita();

    $cita = solapamientoProgramar($mascota, ProfesionalFactory::new()->veterinario()->create(), $inicio);

    expect($cita->mascota_id)->toBe($mascota->id);
    $this->assertDatabaseCount('citas', 2);
})->with([
    'empieza cuando termina la existente' => ['2026-12-01 10:30'],
    'termina cuando empieza la existente' => ['2026-12-01 09:30'],
]);

it('no cuenta una cita cancelada de la mascota', function (): void {
    [$mascota] = solapamientoMascotaConCita(CitaFactory::new()->cancelada());

    $cita = solapamientoProgramar($mascota, ProfesionalFactory::new()->veterinario()->create(), '2026-12-01 10:00');

    expect($cita->estado)->toBe('pendiente');
    $this->assertDatabaseCount('citas', 2);
});

it('reporta primero el conflicto del profesional cuando también se cruza la mascota', function (): void {
    [$mascota, $existente] = solapamientoMascotaConCita();

    expect(solapamientoErrores(fn () => solapamientoProgramar($mascota, $existente->profesional, '2026-12-01 10:15')))
        ->toBe(['inicio' => ['El profesional necesita más tiempo de separación respecto a otra cita.']]);
    $this->assertDatabaseCount('citas', 1);
});

it('muestra el error en mascota_id al agendar por HTTP como Recepcionista', function (): void {
    [$mascota] = solapamientoMascotaConCita();
    $otroProfesional = ProfesionalFactory::new()->veterinario()->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), [
            'propietario_id' => $mascota->propietarios()->firstOrFail()->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => $otroProfesional->id,
            'servicios' => [$servicio->id],
            'inicio' => '2026-12-01T10:15',
            'motivo' => 'Revisión',
        ])
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors(['mascota_id' => SOLAPAMIENTO_MASCOTA]);

    $this->assertDatabaseCount('citas', 1);
    $this->assertDatabaseMissing('citas', ['profesional_id' => $otroProfesional->id]);
});
