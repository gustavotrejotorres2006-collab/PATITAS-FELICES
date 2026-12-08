<?php

/**
 * Profesionales inactivos (L-3/L-5a): `DisponibilidadAgendaService::ensureAvailable()`
 * rechaza a un profesional con `estado` distinto de `activo` antes de evaluar
 * jornada y bloqueos. Un profesional activo sin horarios sigue con agenda libre.
 *
 * Caracteriza también las capas previas que ya filtraban por estado:
 * `portal.citas.store` (regla `exists` sobre `profesional_id`) y
 * `HospitalizacionService::scheduleSurgery()` (consulta con `estado = activo`).
 *
 * 2026-12-01 es martes (ISO 2).
 */

use App\Models\Cita;
use App\Models\Profesional;
use App\Services\CitaService;
use App\Services\HospitalizacionService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const INACTIVO_ERROR_AGENDA = 'El profesional seleccionado está inactivo y no está disponible para agendar.';

/**
 * Agenda con `CitaService::schedule()` (sin controlador) una cita de 30 minutos.
 */
function inactivoProgramar(Profesional $profesional, string $inicio): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection([ServicioFactory::new()->duracion(30)->create()]),
        CarbonImmutable::parse($inicio),
        false,
        null,
        UserFactory::new()->recepcionista()->create()->id,
    );
}

/**
 * Ejecuta la acción y devuelve los errores de validación que lanza (vacío si no lanza).
 *
 * @return array<string, list<string>>
 */
function inactivoErrores(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

/**
 * Datos de una cirugía de 60 minutos para la atención y el anestesiólogo indicados.
 *
 * @return array<string, mixed>
 */
function inactivoDatosCirugia(int $atencionId, int $cirujanoId, int $anestesiologoId): array
{
    return [
        'atencion_id' => $atencionId,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $cirujanoId,
        'anestesiologo_id' => $anestesiologoId,
        'programada_at' => '2026-12-01T10:00',
        'duracion_minutos' => 60,
        'consentimiento_firmado' => '1',
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

describe('CitaService::schedule()', function (): void {
    it('rechaza al profesional inactivo sin horarios', function (): void {
        $profesional = ProfesionalFactory::new()->inactivo()->create();

        expect(inactivoErrores(fn () => inactivoProgramar($profesional, '2026-12-01 10:00')))
            ->toBe(['inicio' => [INACTIVO_ERROR_AGENDA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('rechaza al profesional inactivo aunque la cita caiga dentro de su jornada', function (): void {
        $profesional = ProfesionalFactory::new()->inactivo()->conHorario([2], '09:00', '18:00')->create();

        expect(inactivoErrores(fn () => inactivoProgramar($profesional, '2026-12-01 10:00')))
            ->toBe(['inicio' => [INACTIVO_ERROR_AGENDA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('evalúa el estado antes que la jornada y los bloqueos', function (): void {
        $profesional = ProfesionalFactory::new()->inactivo()
            ->conHorario([2], '09:00', '10:00')
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 22:00'), CarbonImmutable::parse('2026-12-01 23:30'))
            ->create();

        expect(inactivoErrores(fn () => inactivoProgramar($profesional, '2026-12-01 22:30')))
            ->toBe(['inicio' => [INACTIVO_ERROR_AGENDA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('acepta al profesional activo sin horarios a cualquier hora', function (string $inicio): void {
        $profesional = ProfesionalFactory::new()->create();

        $cita = inactivoProgramar($profesional, $inicio);

        expect($cita->profesional_id)->toBe($profesional->id)
            ->and($cita->inicio->format('Y-m-d H:i'))->toBe($inicio);
        $this->assertDatabaseCount('citas', 1);
    })->with([
        'madrugada' => ['2026-12-01 03:00'],
        'noche' => ['2026-12-01 23:00'],
    ]);
});

describe('HospitalizacionService::scheduleSurgery()', function (): void {
    it('rechaza la cirugía con cirujano inactivo en cirujano_id antes de evaluar la agenda', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->create();
        $cirujano = $atencion->profesional;
        $cirujano->update(['estado' => 'inactivo']);
        $anestesiologo = ProfesionalFactory::new()->veterinario()->create();

        $errores = inactivoErrores(fn () => app(HospitalizacionService::class)->scheduleSurgery(
            inactivoDatosCirugia($atencion->id, $cirujano->id, $anestesiologo->id),
            $cirujano->user,
        ));

        expect($errores)->toBe(['cirujano_id' => ['Selecciona profesionales activos para el procedimiento.']]);
        $this->assertDatabaseCount('cirugias', 0);
    });

    it('rechaza la cirugía con anestesiólogo inactivo también en cirujano_id', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->create();
        $cirujano = $atencion->profesional;
        $anestesiologo = ProfesionalFactory::new()->veterinario()->inactivo()->create();

        $errores = inactivoErrores(fn () => app(HospitalizacionService::class)->scheduleSurgery(
            inactivoDatosCirugia($atencion->id, $cirujano->id, $anestesiologo->id),
            $cirujano->user,
        ));

        expect($errores)->toBe(['cirujano_id' => ['Selecciona profesionales activos para el procedimiento.']]);
        $this->assertDatabaseCount('cirugias', 0);
    });
});

describe('portal.citas.store', function (): void {
    it('rechaza al profesional inactivo con un error de validación sin crear la cita', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();
        $profesional = ProfesionalFactory::new()->inactivo()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->from(route('portal.citas.create'))
            ->post(route('portal.citas.store'), [
                'propietario_id' => $mascota->propietarios()->firstOrFail()->id,
                'mascota_id' => $mascota->id,
                'profesional_id' => $profesional->id,
                'servicios' => [ServicioFactory::new()->duracion(30)->create()->id],
                'inicio' => '2026-12-01T10:00',
            ])
            ->assertRedirect(route('portal.citas.create'))
            ->assertSessionHasErrors('profesional_id');

        $this->assertDatabaseCount('citas', 0);
    });
});
