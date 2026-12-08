<?php

/**
 * Disponibilidad de agenda (R3): jornada semanal (`horarios_profesional`) y
 * bloqueos (`bloqueos_agenda`) que aplica `DisponibilidadAgendaService` al agendar
 * citas (`CitaService::schedule()`) y al programar cirugías (`portal.cirugias.store`).
 *
 * Fechas de referencia: 2026-11-30 es lunes (ISO 1), 2026-12-01 es martes (ISO 2)
 * y 2026-12-06 es domingo (ISO 7).
 */

use App\Models\Cita;
use App\Models\Profesional;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\HorarioProfesionalFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const DISPONIBILIDAD_FUERA_DE_JORNADA = 'El horario solicitado está fuera de la jornada del profesional.';
const DISPONIBILIDAD_AGENDA_BLOQUEADA = 'La agenda del profesional está bloqueada en ese horario.';

/**
 * Agenda con `CitaService::schedule()` una cita de un servicio de precio 100.00 y la duración indicada.
 */
function disponibilidadProgramar(Profesional $profesional, string $inicio, int $duracion = 30, bool $urgente = false): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection([ServicioFactory::new()->duracion($duracion)->create(['precio' => '100.00'])]),
        CarbonImmutable::parse($inicio),
        $urgente,
        null,
        $profesional->user_id,
    );
}

/**
 * Ejecuta la acción y devuelve los errores de validación que lanza (vacío si no lanza).
 *
 * @return array<string, list<string>>
 */
function disponibilidadErrores(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

/**
 * Envía `portal.cirugias.store` como el cirujano (profesional de la atención),
 * con el anestesiólogo y el horario indicados.
 */
function disponibilidadProgramarCirugia(Profesional $anestesiologo, string $programadaAt, int $duracion, ?Closure $configurarCirujano = null): TestResponse
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $cirujano = $atencion->profesional;

    if ($configurarCirujano !== null) {
        $configurarCirujano($cirujano);
    }

    return test()->actingAs($cirujano->user)
        ->from(route('portal.hospitalizaciones.index'))
        ->post(route('portal.cirugias.store'), [
            'atencion_id' => $atencion->id,
            'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
            'cirujano_id' => $cirujano->id,
            'anestesiologo_id' => $anestesiologo->id,
            'programada_at' => $programadaAt,
            'duracion_minutos' => $duracion,
            'consentimiento_firmado' => '1',
        ]);
}

/**
 * Crea un veterinario sin horarios configurados.
 */
function disponibilidadVeterinario(): Profesional
{
    return ProfesionalFactory::new()->veterinario()->create();
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

describe('profesional sin horarios activos', function (): void {
    it('acepta la cita a cualquier hora', function (): void {
        $cita = disponibilidadProgramar(disponibilidadVeterinario(), '2026-12-01 23:00');

        expect($cita->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 23:00');
        $this->assertDatabaseCount('citas', 1);
    });

    it('rechaza la cita si cruza un bloqueo propio', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 10:00'), CarbonImmutable::parse('2026-12-01 11:00'))
            ->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 10:30')))
            ->toBe(['inicio' => [DISPONIBILIDAD_AGENDA_BLOQUEADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('no aplica restricción cuando su único horario está inactivo', function (): void {
        $profesional = disponibilidadVeterinario();
        HorarioProfesionalFactory::new()->inactivo()->dia(2)->entre('09:00', '10:00')
            ->create(['profesional_id' => $profesional->id]);

        $cita = disponibilidadProgramar($profesional, '2026-12-01 15:00');

        expect($cita->profesional_id)->toBe($profesional->id);
        $this->assertDatabaseCount('citas', 1);
    });
});

describe('jornada configurada', function (): void {
    it('acepta la cita que coincide exactamente con los bordes de la franja', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([2], '09:00', '10:00')->create();

        $cita = disponibilidadProgramar($profesional, '2026-12-01 09:00', 60);

        expect($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-01 10:00');
    });

    it('rechaza la cita que sale un minuto de la franja', function (string $inicio): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([2], '09:00', '10:00')->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, $inicio, 60)))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    })->with([
        'inicia un minuto antes' => ['2026-12-01 08:59'],
        'termina un minuto después' => ['2026-12-01 09:01'],
    ]);

    it('rechaza la cita en un día de la semana sin horario', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([1], '08:00', '20:00')->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 10:00')))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
    });

    it('acepta el domingo cuando el horario usa dia_semana 7', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([7], '09:00', '13:00')->create();

        $cita = disponibilidadProgramar($profesional, '2026-12-06 10:00');

        expect($cita->inicio->format('Y-m-d H:i'))->toBe('2026-12-06 10:00');
    });

    it('rechaza la cita que cruza la medianoche aunque ambos días tengan horario', function (): void {
        $profesional = disponibilidadVeterinario();
        HorarioProfesionalFactory::new()->dia(2)->entre('20:00', '23:59')->create(['profesional_id' => $profesional->id]);
        HorarioProfesionalFactory::new()->dia(3)->entre('00:00', '02:00')->create(['profesional_id' => $profesional->id]);

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 23:45')))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('trata igual las horas guardadas con y sin segundos', function (string $horaInicio, string $horaFin): void {
        $profesional = disponibilidadVeterinario();
        HorarioProfesionalFactory::new()->dia(2)->entre($horaInicio, $horaFin)->create(['profesional_id' => $profesional->id]);

        $cita = disponibilidadProgramar($profesional, '2026-12-01 09:00', 60);

        expect($cita->profesional_id)->toBe($profesional->id)
            ->and(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 08:59', 30)))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
    })->with([
        'formato H:i' => ['09:00', '10:00'],
        'formato H:i:s' => ['09:00:00', '10:00:00'],
    ]);

    it('exige que la cita quepa completa en una sola franja del día', function (): void {
        $profesional = disponibilidadVeterinario();
        HorarioProfesionalFactory::new()->dia(2)->entre('09:00', '13:00')->create(['profesional_id' => $profesional->id]);
        HorarioProfesionalFactory::new()->dia(2)->entre('15:00', '19:00')->create(['profesional_id' => $profesional->id]);

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 12:30', 180)))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);

        $cita = disponibilidadProgramar($profesional, '2026-12-01 15:00', 30);

        expect($cita->fin->format('H:i'))->toBe('15:30');
        $this->assertDatabaseCount('citas', 1);
    });

    it('rechaza una cita urgente fuera de la jornada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([2], '09:00', '13:00')->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 18:00', 30, true)))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('valida la jornada antes que los bloqueos', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()
            ->conHorario([2], '09:00', '13:00')
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 17:00'), CarbonImmutable::parse('2026-12-01 19:00'))
            ->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 18:00')))
            ->toBe(['inicio' => [DISPONIBILIDAD_FUERA_DE_JORNADA]]);
    });

    it('mantiene el recargo fuera de 08:00-20:00 aunque la jornada lo cubra', function (string $inicio): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([2], '06:00', '22:00')->create();

        $cita = disponibilidadProgramar($profesional, $inicio);

        expect((float) $cita->servicios->first()->pivot->precio)->toBe(130.0);
    })->with([
        'antes de las 08:00' => ['2026-12-01 07:00'],
        'después de las 20:00' => ['2026-12-01 20:30'],
    ]);
});

describe('bloqueos de agenda', function (): void {
    it('rechaza la cita que cruza un bloqueo del profesional', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->conHorario([2])->create();
        BloqueoAgendaFactory::new()->paraProfesional($profesional)
            ->entre(CarbonImmutable::parse('2026-12-01 12:00'), CarbonImmutable::parse('2026-12-01 14:00'))
            ->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar($profesional, '2026-12-01 11:45')))
            ->toBe(['inicio' => [DISPONIBILIDAD_AGENDA_BLOQUEADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('ignora el bloqueo de otro profesional', function (): void {
        $profesional = disponibilidadVeterinario();
        BloqueoAgendaFactory::new()
            ->entre(CarbonImmutable::parse('2026-12-01 12:00'), CarbonImmutable::parse('2026-12-01 14:00'))
            ->create();

        $cita = disponibilidadProgramar($profesional, '2026-12-01 12:30');

        expect($cita->profesional_id)->toBe($profesional->id);
    });

    it('rechaza la cita durante un cierre de toda la clínica', function (): void {
        BloqueoAgendaFactory::new()->global()
            ->entre(CarbonImmutable::parse('2026-12-01 00:00'), CarbonImmutable::parse('2026-12-02 00:00'))
            ->create();

        expect(disponibilidadErrores(fn () => disponibilidadProgramar(disponibilidadVeterinario(), '2026-12-01 10:00')))
            ->toBe(['inicio' => [DISPONIBILIDAD_AGENDA_BLOQUEADA]]);
    });

    it('acepta la cita que solo toca los bordes de los bloqueos', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 08:00'), CarbonImmutable::parse('2026-12-01 09:00'))
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 09:30'), CarbonImmutable::parse('2026-12-01 11:00'))
            ->create();

        $cita = disponibilidadProgramar($profesional, '2026-12-01 09:00', 30);

        expect($cita->fin->format('H:i'))->toBe('09:30');
    });
});

describe('cirugías', function (): void {
    it('rechaza la cirugía si el cirujano está fuera de su jornada', function (): void {
        $respuesta = disponibilidadProgramarCirugia(
            disponibilidadVeterinario(),
            '2026-12-01T11:30',
            60,
            fn (Profesional $cirujano) => HorarioProfesionalFactory::new()->dia(2)->entre('08:00', '12:00')
                ->create(['profesional_id' => $cirujano->id]),
        );

        $respuesta->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
            ->assertSessionHasErrors(['programada_at' => DISPONIBILIDAD_FUERA_DE_JORNADA]);
        $this->assertDatabaseCount('cirugias', 0);
    });

    it('rechaza la cirugía si el anestesiólogo tiene la agenda bloqueada', function (): void {
        $anestesiologo = ProfesionalFactory::new()->veterinario()
            ->conBloqueo(CarbonImmutable::parse('2026-12-01 10:00'), CarbonImmutable::parse('2026-12-01 11:00'))
            ->create();

        disponibilidadProgramarCirugia($anestesiologo, '2026-12-01T10:30', 60)
            ->assertSessionHasErrors(['programada_at' => DISPONIBILIDAD_AGENDA_BLOQUEADA]);
        $this->assertDatabaseCount('cirugias', 0);
    });

    it('acepta la cirugía que cabe en la jornada sin contar el margen de 90 minutos', function (): void {
        $anestesiologo = ProfesionalFactory::new()->veterinario()->conHorario([2], '10:00', '11:00')->create();

        disponibilidadProgramarCirugia(
            $anestesiologo,
            '2026-12-01T10:00',
            60,
            fn (Profesional $cirujano) => HorarioProfesionalFactory::new()->dia(2)->entre('10:00', '11:00')
                ->create(['profesional_id' => $cirujano->id]),
        )
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']));

        $this->assertDatabaseCount('cirugias', 1);
        $this->assertDatabaseHas('cirugias', [
            'anestesiologo_id' => $anestesiologo->id,
            'programada_at' => '2026-12-01 10:00:00',
            'duracion_minutos' => 60,
        ]);
    });
});
