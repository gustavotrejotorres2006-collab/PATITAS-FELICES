<?php

/**
 * Inasistencia de citas (`PATCH portal.citas.no-asistio`, `CitaService::markNoShow()`):
 * solo citas pendientes o confirmadas, desde su hora de inicio y sin atención.
 * Es irreversible, registra `cita_no_asistio` y libera el horario (la cita deja
 * de ocupar la agenda y ya no puede atenderse).
 */

use App\Models\Auditoria;
use App\Models\Cita;
use App\Models\User;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:00:00'));
    $this->recepcionista = UserFactory::new()->recepcionista()->create();
});

/**
 * Cita de 10:00 a 11:00 del 26 de noviembre de 2026 con un servicio de 60 minutos.
 */
function inasistenciaCita(?CitaFactory $factory = null): Cita
{
    return ($factory ?? CitaFactory::new())
        ->programadaPara(CarbonImmutable::parse('2026-11-26 10:00'), 60)
        ->conServicio(ServicioFactory::new()->duracion(60)->create())
        ->create();
}

it('marca la inasistencia desde la hora de inicio y registra la auditoría', function (Closure $factory): void {
    $cita = inasistenciaCita($factory());
    $estadoAnterior = $cita->estado;

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.no-asistio', $cita))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHasNoErrors();

    $auditoria = Auditoria::query()->where('accion', 'cita_no_asistio')->sole();

    expect($cita->fresh()->estado)->toBe('no_asistio')
        ->and($cita->fresh()->etiquetaEstado())->toBe('No asistió')
        ->and($auditoria->entidad_id)->toBe($cita->id)
        ->and($auditoria->user_id)->toBe($this->recepcionista->id)
        ->and($auditoria->datos_anteriores)->toBe(['estado' => $estadoAnterior])
        ->and($auditoria->datos_nuevos)->toBe(['estado' => 'no_asistio']);
})->with([
    'pendiente' => [fn (): CitaFactory => CitaFactory::new()],
    'confirmada' => [fn (): CitaFactory => CitaFactory::new()->confirmada()],
]);

it('rechaza marcar la inasistencia antes de la hora de inicio', function (): void {
    $cita = inasistenciaCita();
    $this->travelTo(CarbonImmutable::parse('2026-11-26 09:59:00'));

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.no-asistio', $cita))
        ->assertSessionHasErrors(['cita' => 'La inasistencia solo puede marcarse a partir de la hora de inicio de la cita.']);

    expect($cita->fresh()->estado)->toBe('pendiente');
});

it('rechaza marcar la inasistencia de una cita con atención', function (): void {
    $cita = inasistenciaCita();
    AtencionFactory::new()->create(['cita_id' => $cita->id]);

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.no-asistio', $cita))
        ->assertSessionHasErrors(['cita' => 'La cita ya tiene una atención registrada; no puede marcarse como inasistencia.']);

    expect($cita->fresh()->estado)->toBe('pendiente');
});

it('rechaza marcar la inasistencia de citas cerradas y es irreversible', function (Closure $factory): void {
    $cita = inasistenciaCita($factory());
    $estadoOriginal = $cita->estado;

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.no-asistio', $cita))
        ->assertSessionHasErrors(['cita' => 'Solo se puede marcar la inasistencia de citas pendientes o confirmadas.']);

    expect($cita->fresh()->estado)->toBe($estadoOriginal);
})->with([
    'cancelada' => [fn (): CitaFactory => CitaFactory::new()->cancelada()],
    'completada' => [fn (): CitaFactory => CitaFactory::new()->completada()],
    'ya marcada como no asistió' => [fn (): CitaFactory => CitaFactory::new()->noAsistio()],
]);

it('libera el resto del horario del profesional y de la mascota', function (): void {
    $cita = inasistenciaCita();
    $this->travelTo(CarbonImmutable::parse('2026-11-26 10:05:00'));
    app(CitaService::class)->markNoShow($cita, $this->recepcionista->id);

    $nueva = app(CitaService::class)->schedule(
        $cita->mascota,
        $cita->propietario,
        $cita->profesional,
        new Collection([ServicioFactory::new()->duracion(30)->create()]),
        CarbonImmutable::parse('2026-11-26 10:30'),
        false,
        null,
        $this->recepcionista->id,
    );

    expect($nueva->inicio->format('H:i'))->toBe('10:30')
        ->and($nueva->profesional_id)->toBe($cita->profesional_id)
        ->and($nueva->mascota_id)->toBe($cita->mascota_id);
});

it('desaparece de las citas por atender y ya no puede atenderse', function (): void {
    $cita = inasistenciaCita();
    /** @var User $veterinario */
    $veterinario = $cita->profesional->user;
    app(CitaService::class)->markNoShow($cita, $this->recepcionista->id);

    $this->actingAs($veterinario)
        ->get(route('portal.atenciones.index'))
        ->assertOk()
        ->assertDontSee(route('portal.atenciones.create', $cita), false);

    $this->actingAs($veterinario)
        ->get(route('portal.atenciones.create', $cita))
        ->assertNotFound();
});

it('muestra la acción No asistió solo desde la hora de inicio', function (): void {
    $iniciada = inasistenciaCita();
    $futura = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-11-26 15:00'))->create();

    $this->actingAs($this->recepcionista)
        ->get(route('portal.citas.index'))
        ->assertOk()
        ->assertSee(route('portal.citas.no-asistio', $iniciada), false)
        ->assertSee('data-confirmacion="¿Marcar la cita '.$iniciada->folio.' como inasistencia? Esta acción no se puede deshacer."', false)
        ->assertDontSee(route('portal.citas.no-asistio', $futura), false);
});

it('lista en «Sin resolver» solo las citas abiertas cuyo horario ya terminó, de la más antigua a la más reciente', function (): void {
    $crear = fn (string $inicio, ?CitaFactory $factory = null): Cita => ($factory ?? CitaFactory::new())
        ->programadaPara(CarbonImmutable::parse($inicio))
        ->create();

    $pendientePasada = $crear('2026-11-26 08:00');
    $confirmadaPasada = $crear('2026-11-25 16:00', CitaFactory::new()->confirmada());
    $crear('2026-11-26 07:00', CitaFactory::new()->cancelada());
    $crear('2026-11-26 07:30', CitaFactory::new()->completada());
    $crear('2026-11-26 06:30', CitaFactory::new()->noAsistio());
    $crear('2026-11-26 09:45');
    $crear('2026-11-26 15:00');

    $citas = $this->actingAs($this->recepcionista)
        ->get(route('portal.citas.index', ['periodo' => 'sin_resolver']))
        ->assertOk()
        ->assertSee('Sin resolver')
        ->viewData('citas');

    expect($citas->pluck('id')->all())->toBe([$confirmadaPasada->id, $pendientePasada->id]);
});
