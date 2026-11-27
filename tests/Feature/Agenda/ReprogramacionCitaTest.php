<?php

/**
 * Reprogramación de citas (`GET/PATCH portal.citas.reprogramar`,
 * `CitaService::reschedule()`):
 *
 * - Aplica las mismas reglas de agenda que `schedule()` (jornada, bloqueos,
 *   separación 30/90, cirugías y solapamiento de la mascota) sin que la cita
 *   choque consigo misma.
 * - Recalcula duración y precios (recargo fuera de horario) con el catálogo vigente.
 * - Una cita confirmada vuelve a pendiente y pierde su confirmación.
 * - Registra `cita_reprogramada` con el horario anterior y el nuevo.
 * - Rechaza citas con atención, cerradas o con servicios ya no disponibles.
 */

use App\Models\Auditoria;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Día de las citas: jueves 26 de noviembre de 2026 (día ISO 4).
 */
const REPROGRAMACION_FECHA = '2026-11-26';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
    $this->recepcionista = UserFactory::new()->recepcionista()->create();
});

/**
 * Profesional con jornada de 09:00 a 14:00 el día de las citas.
 */
function reprogramacionProfesional(): Profesional
{
    return ProfesionalFactory::new()
        ->conHorario([CarbonImmutable::parse(REPROGRAMACION_FECHA)->isoWeekday()], '09:00', '14:00')
        ->create();
}

/**
 * Cita de 10:00 a 10:30 con un servicio de 30 minutos a 350.00.
 */
function reprogramacionCita(Profesional $profesional, ?CitaFactory $factory = null, ?Servicio $servicio = null): Cita
{
    return ($factory ?? CitaFactory::new())
        ->programadaPara(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 10:00'))
        ->conServicio($servicio ?? ServicioFactory::new()->duracion(30)->create())
        ->create(['profesional_id' => $profesional->id]);
}

/**
 * Envía la reprogramación como recepcionista desde el formulario.
 *
 * @param  array<string, mixed>  $extra
 */
function reprogramar(Cita $cita, string $hora, ?Profesional $profesional = null, array $extra = [], string $fecha = REPROGRAMACION_FECHA): TestResponse
{
    return test()->actingAs(test()->recepcionista)
        ->from(route('portal.citas.reprogramar', $cita))
        ->patch(route('portal.citas.reprogramar.update', $cita), array_merge([
            'inicio' => "{$fecha}T{$hora}",
            'profesional_id' => ($profesional ?? $cita->profesional)->id,
        ], $extra));
}

/**
 * Cirugía programada de 60 minutos a la hora indicada en la que participa el profesional.
 */
function reprogramacionCirugia(Profesional $profesional, string $hora): Cirugia
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    return Cirugia::query()->create([
        'folio' => 'CIR-REPROG-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $profesional->id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => CarbonImmutable::parse(REPROGRAMACION_FECHA.' '.$hora),
        'duracion_minutos' => 60,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

describe('reglas de agenda', function (): void {
    it('reprograma dentro de la jornada y muestra la agenda del nuevo día', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());

        reprogramar($cita, '12:00')
            ->assertRedirect(route('portal.citas.index', ['fecha' => REPROGRAMACION_FECHA]))
            ->assertSessionHasNoErrors();

        $cita->refresh();

        expect($cita->inicio->toDateTimeString())->toBe('2026-11-26 12:00:00')
            ->and($cita->fin->toDateTimeString())->toBe('2026-11-26 12:30:00')
            ->and($cita->servicios)->toHaveCount(1);
    });

    it('rechaza horarios fuera de la jornada o bloqueados', function (string $hora, bool $conBloqueo): void {
        $profesional = reprogramacionProfesional();

        if ($conBloqueo) {
            BloqueoAgendaFactory::new()
                ->paraProfesional($profesional)
                ->entre(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 12:00'), CarbonImmutable::parse(REPROGRAMACION_FECHA.' 13:00'))
                ->create();
        }

        $cita = reprogramacionCita($profesional);

        reprogramar($cita, $hora)
            ->assertRedirect(route('portal.citas.reprogramar', $cita))
            ->assertSessionHasErrors('inicio');

        expect($cita->fresh()->inicio->format('H:i'))->toBe('10:00');
    })->with([
        'fuera de la jornada' => ['15:00', false],
        'bloqueo del profesional' => ['12:00', true],
    ]);

    it('exige 30 minutos de separación con otra cita del profesional', function (): void {
        $profesional = reprogramacionProfesional();
        $cita = reprogramacionCita($profesional);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 12:00'))
            ->conServicio()
            ->create(['profesional_id' => $profesional->id]);

        reprogramar($cita, '11:30')
            ->assertSessionHasErrors(['inicio' => 'El profesional necesita más tiempo de separación respecto a otra cita.']);
        reprogramar($cita, '11:00')->assertSessionHasNoErrors();
    });

    it('exige 90 minutos de separación con una cita que incluye cirugía', function (): void {
        $profesional = reprogramacionProfesional();
        $cita = reprogramacionCita($profesional);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 13:00'))
            ->conServicio(ServicioFactory::new()->cirugia()->create())
            ->create(['profesional_id' => $profesional->id]);

        reprogramar($cita, '11:30')
            ->assertSessionHasErrors(['inicio' => 'El profesional necesita más tiempo de separación respecto a otra cita.']);
        reprogramar($cita, '11:00')->assertSessionHasNoErrors();
    });

    it('rechaza horarios a menos de 90 minutos de una cirugía programada', function (): void {
        $profesional = reprogramacionProfesional();
        $cita = reprogramacionCita($profesional);
        reprogramacionCirugia($profesional, '12:00');

        reprogramar($cita, '13:00')
            ->assertSessionHasErrors(['inicio' => 'El profesional tiene una cirugía programada en ese horario.']);
    });

    it('rechaza un horario que se cruza con otra cita de la mascota', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 12:00'))
            ->create(['mascota_id' => $cita->mascota_id]);

        reprogramar($cita, '12:15')
            ->assertSessionHasErrors(['mascota_id' => 'La mascota ya tiene una cita que se cruza con ese horario.']);
    });

    it('no choca con su propia franja al moverla a un horario contiguo o superpuesto', function (string $hora): void {
        $cita = reprogramacionCita(reprogramacionProfesional());

        reprogramar($cita, $hora)->assertSessionHasNoErrors();

        expect($cita->fresh()->inicio->format('H:i'))->toBe($hora);
    })->with(['10:15', '10:30']);

    it('cambia el profesional de la cita', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());
        $otroProfesional = reprogramacionProfesional();

        reprogramar($cita, '10:00', $otroProfesional)->assertSessionHasNoErrors();

        expect($cita->fresh()->profesional_id)->toBe($otroProfesional->id);
    });

    it('permite reprogramar una cita pendiente cuyo horario ya pasó', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());
        $this->travelTo(CarbonImmutable::parse('2026-11-26 12:00:00'));

        reprogramar($cita, '13:00')->assertSessionHasNoErrors();

        expect($cita->fresh()->inicio->format('H:i'))->toBe('13:00');
    });
});

describe('precios, estado y auditoría', function (): void {
    it('aplica y retira el recargo fuera de horario al recalcular los precios', function (): void {
        $cita = reprogramacionCita(ProfesionalFactory::new()->create());

        reprogramar($cita, '21:00')->assertSessionHasNoErrors();
        expect((float) $cita->fresh()->servicios->sole()->pivot->precio)->toBe(455.0);

        reprogramar($cita, '10:00')->assertSessionHasNoErrors();
        expect((float) $cita->fresh()->servicios->sole()->pivot->precio)->toBe(350.0);
    });

    it('devuelve a pendiente una cita confirmada y limpia su confirmación', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional(), CitaFactory::new()->confirmada()->state(['confirmado_por' => UserFactory::new()->recepcionista()]));

        reprogramar($cita, '12:00')->assertSessionHasNoErrors();

        $cita->refresh();

        expect($cita->estado)->toBe('pendiente')
            ->and($cita->confirmado_por)->toBeNull()
            ->and($cita->confirmado_at)->toBeNull();
    });

    it('registra la auditoría con el horario anterior, el nuevo y si hubo motivo, sin su texto', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $cita = reprogramacionCita($profesional);
        $otroProfesional = ProfesionalFactory::new()->create();

        reprogramar($cita, '21:00', $otroProfesional, ['motivo_reprogramacion' => '  El cliente pidió la tarde.  '])
            ->assertSessionHasNoErrors();

        $auditoria = Auditoria::query()->where('accion', 'cita_reprogramada')->sole();

        expect($auditoria->entidad)->toBe('cita')
            ->and($auditoria->entidad_id)->toBe($cita->id)
            ->and($auditoria->user_id)->toBe($this->recepcionista->id)
            ->and($auditoria->datos_anteriores)->toBe([
                'inicio' => '2026-11-26 10:00:00',
                'fin' => '2026-11-26 10:30:00',
                'profesional_id' => $profesional->id,
                'total' => '350.00',
                'estado' => 'pendiente',
            ])
            ->and($auditoria->datos_nuevos)->toBe([
                'inicio' => '2026-11-26 21:00:00',
                'fin' => '2026-11-26 21:30:00',
                'profesional_id' => $otroProfesional->id,
                'total' => '455.00',
                'estado' => 'pendiente',
                'motivo_registrado' => true,
            ])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('El cliente pidió la tarde.');
    });
});

describe('rechazos', function (): void {
    it('rechaza reprogramar si el propietario de la cita ya no está activo o vinculado a la mascota', function (Closure $desvincular): void {
        $cita = reprogramacionCita(reprogramacionProfesional());
        $desvincular($cita);

        reprogramar($cita, '12:00')
            ->assertSessionHasErrors(['cita' => 'El propietario seleccionado no está vinculado a esta mascota.']);

        expect($cita->fresh()->inicio->format('H:i'))->toBe('10:00');
        $this->assertDatabaseMissing('auditoria', ['accion' => 'cita_reprogramada']);
    })->with([
        'propietario inactivo' => [fn (Cita $cita): bool => $cita->propietario->update(['estado' => 'inactivo'])],
        'vínculo inactivo' => [fn (Cita $cita): int => $cita->mascota->propietarios()->updateExistingPivot($cita->propietario_id, ['estado' => 'inactivo'])],
    ]);

    it('rechaza reprogramar una cita con atención', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());
        AtencionFactory::new()->create(['cita_id' => $cita->id]);

        reprogramar($cita, '12:00')
            ->assertSessionHasErrors(['cita' => 'La cita ya tiene una atención registrada y no se puede reprogramar.']);

        expect($cita->fresh()->inicio->format('H:i'))->toBe('10:00');
    });

    it('rechaza reprogramar citas cerradas', function (Closure $factory): void {
        $cita = reprogramacionCita(reprogramacionProfesional(), $factory());

        reprogramar($cita, '12:00')
            ->assertSessionHasErrors(['cita' => 'Solo se pueden reprogramar citas pendientes o confirmadas.']);

        expect($cita->fresh()->inicio->format('H:i'))->toBe('10:00');
    })->with([
        'cancelada' => [fn (): CitaFactory => CitaFactory::new()->cancelada()],
        'no asistió' => [fn (): CitaFactory => CitaFactory::new()->noAsistio()],
        'completada' => [fn (): CitaFactory => CitaFactory::new()->completada()],
    ]);

    it('pide cancelar y crear una nueva cita si un servicio ya no está disponible', function (Closure $retirar): void {
        $servicio = ServicioFactory::new()->duracion(30)->create();
        $cita = reprogramacionCita(reprogramacionProfesional(), servicio: $servicio);
        $retirar($servicio);

        reprogramar($cita, '12:00')
            ->assertSessionHasErrors(['cita' => 'Uno o más servicios de la cita ya no están disponibles. Cancela esta cita y agenda una nueva.']);

        expect($cita->fresh()->inicio->format('H:i'))->toBe('10:00');
    })->with([
        'inactivo' => [fn (Servicio $servicio) => $servicio->update(['activo' => false])],
        'eliminado' => [fn (Servicio $servicio) => $servicio->delete()],
    ]);

    it('valida el nuevo inicio, el profesional y el motivo', function (array $datos, string $campo): void {
        $cita = reprogramacionCita(reprogramacionProfesional());

        $this->actingAs($this->recepcionista)
            ->from(route('portal.citas.reprogramar', $cita))
            ->patch(route('portal.citas.reprogramar.update', $cita), array_merge([
                'inicio' => REPROGRAMACION_FECHA.'T12:00',
                'profesional_id' => $cita->profesional_id,
            ], $datos))
            ->assertSessionHasErrors($campo);
    })->with([
        'inicio pasado' => [['inicio' => '2026-11-24T12:00'], 'inicio'],
        'inicio con otro formato' => [['inicio' => '26/11/2026 12:00'], 'inicio'],
        'sin profesional' => [['profesional_id' => null], 'profesional_id'],
        'profesional inactivo' => [fn (): array => ['profesional_id' => ProfesionalFactory::new()->inactivo()->create()->id], 'profesional_id'],
        'motivo demasiado largo' => [['motivo_reprogramacion' => str_repeat('a', 501)], 'motivo_reprogramacion'],
    ]);
});

describe('formulario', function (): void {
    it('muestra el resumen de la cita y la consulta de horarios que excluye la propia cita', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional());

        $this->actingAs($this->recepcionista)
            ->get(route('portal.citas.reprogramar', $cita))
            ->assertOk()
            ->assertSee($cita->folio)
            ->assertSee('26/11/2026 10:00 a 10:30')
            ->assertSee('data-cita-id="'.$cita->id.'"', false)
            ->assertSee('Consultar horarios')
            ->assertSee('excluir_cita_id', false);
    });

    it('vuelve a la agenda si la cita ya no puede reprogramarse', function (): void {
        $cita = reprogramacionCita(reprogramacionProfesional(), CitaFactory::new()->cancelada());

        $this->actingAs($this->recepcionista)
            ->get(route('portal.citas.reprogramar', $cita))
            ->assertRedirect(route('portal.citas.index'))
            ->assertSessionHasErrors('cita');
    });

    it('enlaza Reprogramar solo en citas abiertas sin atención', function (): void {
        $profesional = reprogramacionProfesional();
        $abierta = reprogramacionCita($profesional);
        $cancelada = CitaFactory::new()->cancelada()->programadaPara(CarbonImmutable::parse(REPROGRAMACION_FECHA.' 12:00'))->create();

        $this->actingAs($this->recepcionista)
            ->get(route('portal.citas.index'))
            ->assertOk()
            ->assertSee(route('portal.citas.reprogramar', $abierta), false)
            ->assertDontSee(route('portal.citas.reprogramar', $cancelada), false);
    });
});
