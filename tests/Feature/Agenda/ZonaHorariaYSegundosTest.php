<?php

/**
 * Zona horaria y segundos (F-1): la aplicación usa `America/Mexico_City` y los
 * formularios `Y-m-d\TH:i` se interpretan con segundos en 0, aunque la hora
 * actual tenga segundos. Se verifica en `portal.citas.store` (`inicio`) y en
 * `portal.atenciones.store` (`fecha_atencion`).
 *
 * La hora actual se fija en 2026-12-01 09:00:37 (hora local); 2026-12-01 es martes (ISO 2).
 */

use App\Models\Cita;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Envía `portal.citas.store` como Administrador con un servicio de 30 minutos
 * para un profesional con jornada del martes de 09:00 a 18:00.
 */
function zonaHorariaAgendar(string $inicio): TestResponse
{
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $profesional = ProfesionalFactory::new()->conHorario([2], '09:00', '18:00')->create();

    return test()->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), [
            'propietario_id' => $mascota->propietarios()->firstOrFail()->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => $profesional->id,
            'servicios' => [ServicioFactory::new()->duracion(30)->create()->id],
            'inicio' => $inicio,
        ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:37'));
});

it('usa la zona horaria de la Ciudad de México', function (): void {
    expect(config('app.timezone'))->toBe('America/Mexico_City')
        ->and(now()->getTimezone()->getName())->toBe('America/Mexico_City');
});

it('guarda la cita con segundos en cero y acepta la que termina justo al cierre de la jornada', function (): void {
    zonaHorariaAgendar('2026-12-01T17:30')
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'));

    $cita = Cita::query()->sole();
    expect($cita->inicio->format('Y-m-d H:i:s'))->toBe('2026-12-01 17:30:00')
        ->and($cita->fin->format('Y-m-d H:i:s'))->toBe('2026-12-01 18:00:00');
    $this->assertDatabaseHas('citas', [
        'id' => $cita->id,
        'inicio' => '2026-12-01 17:30:00',
        'fin' => '2026-12-01 18:00:00',
    ]);
});

it('compara la fecha de la cita con la hora local actual', function (string $inicio, bool $aceptada): void {
    $respuesta = zonaHorariaAgendar($inicio);

    if ($aceptada) {
        $respuesta->assertSessionHasNoErrors()->assertRedirect(route('portal.citas.index'));
    } else {
        $respuesta->assertRedirect(route('portal.citas.create'))
            ->assertSessionHasErrors(['inicio' => 'La fecha y hora de la cita deben ser actuales o futuras.']);
    }

    $this->assertDatabaseCount('citas', $aceptada ? 1 : 0);
})->with([
    'una hora después' => ['2026-12-01T10:00', true],
    'una hora antes' => ['2026-12-01T08:00', false],
]);

it('guarda la fecha de atención con segundos en cero', function (): void {
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    $cita = CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse('2026-12-01 09:00'))
        ->create(['profesional_id' => $profesional->id]);

    $this->actingAs($profesional->user)
        ->post(route('portal.atenciones.store', $cita), [
            'fecha_atencion' => '2026-12-01T09:00',
            'diagnostico' => 'Sano',
            'nota' => 'Sin hallazgos.',
        ])
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('atenciones', [
        'cita_id' => $cita->id,
        'fecha_atencion' => '2026-12-01 09:00:00',
    ]);
});
