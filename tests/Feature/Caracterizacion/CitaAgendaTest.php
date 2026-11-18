<?php

/**
 * Caracterización de las reglas de agenda de `App\Services\CitaService`:
 * recargo fuera de horario, separación entre citas del mismo profesional,
 * margen respecto a cirugías y cancelación.
 *
 * Reglas vigentes:
 * - Recargo ×1.3 si inicio < 08:00, fin > 20:00 o la cita cruza de día (comparación `H:i`).
 * - Separación de 30 min con citas no canceladas del mismo profesional (90 min si la
 *   cita existente incluye cirugía).
 * - Margen de 90 min antes y después de cualquier cirugía programada en la que el
 *   profesional sea cirujano o anestesiólogo.
 */

use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Profesional;
use App\Models\Servicio;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Agenda una cita con `CitaService::schedule()` para el profesional y los servicios indicados.
 *
 * @param  array<int, Servicio>  $servicios
 */
function agendaProgramar(Profesional $profesional, string $inicio, array $servicios = []): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection($servicios === [] ? [ServicioFactory::new()->create()] : $servicios),
        CarbonImmutable::parse($inicio),
        false,
        null,
        $profesional->user_id ?? ProfesionalFactory::new()->veterinario()->create()->user_id,
    );
}

/**
 * Registra una cirugía programada en la que el profesional es anestesiólogo.
 */
function agendaCirugiaConAnestesiologo(Profesional $anestesiologo, string $inicio, int $duracion): Cirugia
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    return Cirugia::query()->create([
        'folio' => 'CIR-AGENDA-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => $anestesiologo->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => $inicio,
        'duracion_minutos' => $duracion,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 07:00:00'));
});

describe('recargo fuera de horario', function (): void {
    it('aplica o no el recargo según el límite horario', function (string $inicio, int $duracion, string $precioEsperado): void {
        $servicio = ServicioFactory::new()->duracion($duracion)->create(['precio' => '100.00']);

        $cita = agendaProgramar(ProfesionalFactory::new()->veterinario()->create(), $inicio, [$servicio]);

        $this->assertDatabaseHas('cita_servicios', [
            'cita_id' => $cita->id,
            'servicio_id' => $servicio->id,
            'precio' => $precioEsperado,
        ]);
    })->with([
        'inicio 07:59 con recargo' => ['2026-12-02 07:59', 30, '130.00'],
        'inicio 08:00 y fin 08:30 sin recargo' => ['2026-12-02 08:00', 30, '100.00'],
        'fin exacto 20:00 sin recargo' => ['2026-12-02 19:30', 30, '100.00'],
        'fin 20:01 con recargo' => ['2026-12-02 19:31', 30, '130.00'],
        'cruce de medianoche con recargo' => ['2026-12-02 23:45', 30, '130.00'],
    ]);

    it('redondea el recargo a dos decimales', function (): void {
        $servicio = ServicioFactory::new()->create(['precio' => '333.33']);

        $cita = agendaProgramar(ProfesionalFactory::new()->veterinario()->create(), '2026-12-02 07:00', [$servicio]);

        expect((float) $cita->servicios->first()->pivot->precio)->toBe(433.33);
    });
});

describe('duración y separación entre citas', function (): void {
    it('calcula el fin con la suma de las duraciones de los servicios', function (): void {
        $servicios = [
            ServicioFactory::new()->duracion(30)->create(),
            ServicioFactory::new()->duracion(45)->create(),
        ];

        $cita = agendaProgramar(ProfesionalFactory::new()->veterinario()->create(), '2026-12-02 09:00', $servicios);

        expect($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-02 10:15')
            ->and($cita->estado)->toBe('pendiente')
            ->and($cita->servicios)->toHaveCount(2);
    });

    it('permite la misma hora con otro profesional', function (): void {
        $existente = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))->create();

        $cita = agendaProgramar(ProfesionalFactory::new()->veterinario()->create(), '2026-12-02 10:00');

        expect($cita->profesional_id)->not->toBe($existente->profesional_id);
        $this->assertDatabaseCount('citas', 2);
    });

    it('permite una cita separada al menos 30 minutos de otra del profesional', function (string $inicio): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))
            ->create(['profesional_id' => $profesional->id]);

        expect(agendaProgramar($profesional, $inicio)->profesional_id)->toBe($profesional->id);
        $this->assertDatabaseCount('citas', 2);
    })->with([
        'termina 30 min antes' => ['2026-12-02 09:00'],
        'inicia 30 min después' => ['2026-12-02 11:00'],
    ]);

    it('rechaza una cita a menos de 30 minutos de otra del profesional', function (string $inicio): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))
            ->create(['profesional_id' => $profesional->id]);

        expect(fn (): Cita => agendaProgramar($profesional, $inicio))
            ->toThrow(ValidationException::class, 'El profesional necesita más tiempo de separación respecto a otra cita.');
        $this->assertDatabaseCount('citas', 1);
    })->with([
        'termina 29 min antes' => ['2026-12-02 09:01'],
        'inicia 29 min después' => ['2026-12-02 10:59'],
    ]);

    it('exige 90 minutos de separación si la cita existente incluye cirugía', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))
            ->conServicio(ServicioFactory::new()->cirugia()->create())
            ->create(['profesional_id' => $profesional->id]);

        expect(fn (): Cita => agendaProgramar($profesional, '2026-12-02 11:59'))
            ->toThrow(ValidationException::class, 'El profesional necesita más tiempo de separación respecto a otra cita.')
            ->and(agendaProgramar($profesional, '2026-12-02 12:00')->exists)->toBeTrue();
    });

    it('bloquea la agenda con citas en estado no cancelado', function (string $estado): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))
            ->create(['profesional_id' => $profesional->id, 'estado' => $estado]);

        expect(fn (): Cita => agendaProgramar($profesional, '2026-12-02 10:00'))
            ->toThrow(ValidationException::class);
    })->with(['pendiente', 'confirmada', 'completada']);

    it('libera el horario de una cita cancelada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        CitaFactory::new()
            ->cancelada()
            ->programadaPara(CarbonImmutable::parse('2026-12-02 10:00'))
            ->create(['profesional_id' => $profesional->id]);

        $cita = agendaProgramar($profesional, '2026-12-02 10:00');

        expect($cita->exists)->toBeTrue();
    });

    it('rechaza agendar servicios quirúrgicos desde la agenda', function (): void {
        expect(fn (): Cita => agendaProgramar(
            ProfesionalFactory::new()->veterinario()->create(),
            '2026-12-02 10:00',
            [ServicioFactory::new()->cirugia()->create()],
        ))->toThrow(ValidationException::class, 'Los procedimientos quirúrgicos deben programarse desde el módulo de quirófano');

        $this->assertDatabaseCount('citas', 0);
    });
});

describe('margen respecto a cirugías', function (): void {
    it('permite la cita del anestesiólogo a 90 minutos exactos de su cirugía', function (string $inicio): void {
        $anestesiologo = ProfesionalFactory::new()->veterinario()->create();
        agendaCirugiaConAnestesiologo($anestesiologo, '2026-12-02 12:00:00', 60);

        expect(agendaProgramar($anestesiologo, $inicio)->profesional_id)->toBe($anestesiologo->id);
    })->with([
        'termina 90 min antes' => ['2026-12-02 10:00'],
        'inicia 90 min después' => ['2026-12-02 14:30'],
    ]);

    it('rechaza la cita del anestesiólogo dentro del margen de su cirugía', function (string $inicio): void {
        $anestesiologo = ProfesionalFactory::new()->veterinario()->create();
        agendaCirugiaConAnestesiologo($anestesiologo, '2026-12-02 12:00:00', 60);

        expect(fn (): Cita => agendaProgramar($anestesiologo, $inicio))
            ->toThrow(ValidationException::class, 'El profesional tiene una cirugía programada en ese horario.');
        $this->assertDatabaseMissing('citas', ['profesional_id' => $anestesiologo->id]);
    })->with([
        'termina 89 min antes' => ['2026-12-02 10:01'],
        'durante la cirugía' => ['2026-12-02 12:15'],
        'inicia 89 min después' => ['2026-12-02 14:29'],
    ]);

    it('ignora las cirugías que ya no están programadas', function (): void {
        $anestesiologo = ProfesionalFactory::new()->veterinario()->create();
        agendaCirugiaConAnestesiologo($anestesiologo, '2026-12-02 12:00:00', 60)->update(['estado' => 'completada']);

        expect(agendaProgramar($anestesiologo, '2026-12-02 12:00')->exists)->toBeTrue();
    });
});

describe('cancelación', function (): void {
    it('cancela citas pendientes o confirmadas', function (string $estado): void {
        $cita = CitaFactory::new()->create(['estado' => $estado]);

        $cancelada = app(CitaService::class)->cancel($cita);

        expect($cancelada->estado)->toBe('cancelada');
        $this->assertDatabaseHas('citas', ['id' => $cita->id, 'estado' => 'cancelada']);
    })->with(['pendiente', 'confirmada']);

    it('rechaza cancelar una cita completada o ya cancelada sin cambiar su estado', function (string $estado): void {
        $cita = CitaFactory::new()->create(['estado' => $estado]);

        try {
            app(CitaService::class)->cancel($cita);
            $this->fail('Se esperaba una ValidationException.');
        } catch (ValidationException $exception) {
            expect($exception->errors())->toBe(['cita' => ['Solo se pueden cancelar citas pendientes o confirmadas.']]);
        }

        $this->assertDatabaseHas('citas', ['id' => $cita->id, 'estado' => $estado]);
    })->with(['completada', 'cancelada']);
});
