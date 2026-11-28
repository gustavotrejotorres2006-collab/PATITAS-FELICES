<?php

/**
 * Reserva futura de quirófanos (P-19).
 *
 * El estado actual del quirófano (disponible, ocupado o en limpieza) no impide
 * programar o reprogramar una cirugía a futuro: la ocupación se controla por
 * solape de horarios. Sí se exige que el espacio sea un quirófano activo, y
 * completar la cirugía sigue requiriendo el quirófano disponible y desinfectado.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\EspacioClinico;
use App\Services\HospitalizacionService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Datos válidos para programar por HTTP una cirugía de la atención el 3 de
 * diciembre a las 10:00 en el quirófano indicado.
 *
 * @return array<string, mixed>
 */
function reservaDatos(Atencion $atencion, EspacioClinico $quirofano): array
{
    return [
        'atencion_id' => $atencion->id,
        'espacio_id' => $quirofano->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'programada_at' => '2026-12-03T10:00',
        'duracion_minutos' => 60,
        'consentimiento_firmado' => '1',
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

it('permite programar a futuro en un quirófano ocupado o en limpieza sin alterar su estado', function (string $estado): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $quirofano = EspacioClinicoFactory::new()->quirofano()->create(['estado' => $estado]);

    $this->actingAs($atencion->profesional->user)
        ->post(route('portal.cirugias.store'), reservaDatos($atencion, $quirofano))
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasNoErrors();

    expect(Cirugia::query()->sole()->espacio_id)->toBe($quirofano->id)
        ->and($quirofano->fresh()->estado)->toBe($estado);
})->with(['ocupado', 'limpieza']);

it('permite reprogramar a un quirófano en limpieza', function (): void {
    $cirugia = CirugiaFactory::new()->create(['programada_at' => CarbonImmutable::parse('2026-12-03 10:00')]);
    $quirofano = EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create();

    $this->actingAs($cirugia->atencion->profesional->user)
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), [
            'espacio_id' => $quirofano->id,
            'cirujano_id' => $cirugia->cirujano_id,
            'anestesiologo_id' => $cirugia->anestesiologo_id,
            'programada_at' => '2026-12-04T10:00',
            'duracion_minutos' => 60,
            'consentimiento_firmado' => '1',
        ])
        ->assertSessionHasNoErrors();

    expect($cirugia->fresh()->espacio_id)->toBe($quirofano->id);
});

it('sigue rechazando el solape con otra cirugía en un quirófano en limpieza', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $quirofano = EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create();
    CirugiaFactory::new()->create([
        'espacio_id' => $quirofano->id,
        'programada_at' => CarbonImmutable::parse('2026-12-03 11:00'),
    ]);

    $this->actingAs($atencion->profesional->user)
        ->post(route('portal.cirugias.store'), reservaDatos($atencion, $quirofano))
        ->assertSessionHasErrors(['programada_at' => 'El quirófano, el cirujano o el anestesiólogo ya tienen un procedimiento en ese horario.']);

    $this->assertDatabaseCount('cirugias', 1);
});

it('rechaza programar en un espacio inactivo o que no es quirófano', function (EspacioClinicoFactory $factory): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    $this->actingAs($atencion->profesional->user)
        ->post(route('portal.cirugias.store'), reservaDatos($atencion, $factory->create()))
        ->assertSessionHasErrorsIn('programarCirugia', 'espacio_id');

    $this->assertDatabaseCount('cirugias', 0);
})->with([
    'quirófano inactivo' => [fn (): EspacioClinicoFactory => EspacioClinicoFactory::new()->quirofano()->inactivo()],
    'cama de hospitalización' => [fn (): EspacioClinicoFactory => EspacioClinicoFactory::new()->hospitalizacion()],
]);

it('rechaza reprogramar a un quirófano inactivo', function (): void {
    $cirugia = CirugiaFactory::new()->create(['programada_at' => CarbonImmutable::parse('2026-12-03 10:00')]);
    $espacioOriginal = $cirugia->espacio_id;

    $this->actingAs($cirugia->atencion->profesional->user)
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), [
            'espacio_id' => EspacioClinicoFactory::new()->quirofano()->inactivo()->create()->id,
            'cirujano_id' => $cirugia->cirujano_id,
            'anestesiologo_id' => $cirugia->anestesiologo_id,
            'programada_at' => '2026-12-04T10:00',
            'duracion_minutos' => 60,
            'consentimiento_firmado' => '1',
        ])
        ->assertSessionHasErrors('espacio_id');

    expect($cirugia->fresh()->espacio_id)->toBe($espacioOriginal);
});

it('sigue exigiendo el quirófano desinfectado para completar una cirugía reservada en limpieza', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $quirofano = EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create();
    $this->actingAs($atencion->profesional->user)
        ->post(route('portal.cirugias.store'), reservaDatos($atencion, $quirofano))
        ->assertSessionHasNoErrors();
    $cirugia = Cirugia::query()->sole();

    $this->travelTo(CarbonImmutable::parse('2026-12-03 11:00:00'));

    expect(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, [], $atencion->profesional->user))
        ->toThrow(ValidationException::class, 'El quirófano debe estar disponible y desinfectado para cerrar la cirugía.');
    expect($cirugia->fresh()->estado)->toBe('programada');
});

it('lista en el formulario todos los quirófanos activos con su estado actual', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    EspacioClinicoFactory::new()->quirofano()->create(['nombre' => 'Quirófano Alfa']);
    EspacioClinicoFactory::new()->quirofano()->ocupado()->create(['nombre' => 'Quirófano Berilo']);
    EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create(['nombre' => 'Quirófano Cuarzo']);
    EspacioClinicoFactory::new()->quirofano()->inactivo()->create(['nombre' => 'Quirófano Dado de baja']);

    $this->actingAs($atencion->profesional->user)
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertOk()
        ->assertSeeInOrder(['Quirófano Alfa · Disponible', 'Quirófano Berilo · Ocupado', 'Quirófano Cuarzo · En limpieza'])
        ->assertDontSee('Quirófano Dado de baja');
});
