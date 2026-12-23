<?php

/**
 * Confirmación de citas (`PATCH portal.citas.confirmar`, `CitaService::confirm()`):
 * solo citas pendientes, futuras y sin atención; guarda quién y cuándo confirmó
 * y registra `cita_confirmada` en la auditoría.
 */

use App\Models\Auditoria;
use App\Models\Cita;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 09:00:00'));
    $this->recepcionista = UserFactory::new()->recepcionista()->create();
});

it('confirma una cita pendiente futura y registra la auditoría', function (): void {
    $cita = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-11-26 10:00'))->create();

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.confirmar', $cita))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHas('success', 'Cita de '.$cita->mascota->nombre.', 26/11/2026 10:00, confirmada.');

    $cita->refresh();
    $auditoria = Auditoria::query()->where('accion', 'cita_confirmada')->sole();

    expect($cita->estado)->toBe('confirmada')
        ->and($cita->confirmado_por)->toBe($this->recepcionista->id)
        ->and($cita->confirmado_at->toDateTimeString())->toBe('2026-11-25 09:00:00')
        ->and($auditoria->entidad)->toBe('cita')
        ->and($auditoria->entidad_id)->toBe($cita->id)
        ->and($auditoria->user_id)->toBe($this->recepcionista->id)
        ->and($auditoria->datos_anteriores)->toBe(['estado' => 'pendiente'])
        ->and($auditoria->datos_nuevos)->toBe(['estado' => 'confirmada']);
});

it('rechaza confirmar citas que no están pendientes', function (Closure $crear): void {
    /** @var Cita $cita */
    $cita = $crear();
    $estadoOriginal = $cita->estado;

    $this->actingAs($this->recepcionista)
        ->from(route('portal.citas.index'))
        ->patch(route('portal.citas.confirmar', $cita))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHasErrors(['cita' => 'Solo se pueden confirmar citas pendientes.']);

    expect($cita->fresh()->estado)->toBe($estadoOriginal)
        ->and(Auditoria::query()->where('accion', 'cita_confirmada')->exists())->toBeFalse();
})->with([
    'cancelada' => [fn (): Cita => CitaFactory::new()->cancelada()->create()],
    'completada' => [fn (): Cita => CitaFactory::new()->completada()->create()],
    'confirmada' => [fn (): Cita => CitaFactory::new()->confirmada()->create()],
    'no asistió' => [fn (): Cita => CitaFactory::new()->noAsistio()->create()],
]);

it('rechaza confirmar una cita cuya hora de inicio ya pasó', function (): void {
    $cita = CitaFactory::new()->enCurso()->create();

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.confirmar', $cita))
        ->assertSessionHasErrors(['cita' => 'No se puede confirmar una cita cuya hora de inicio ya pasó.']);

    expect($cita->fresh()->estado)->toBe('pendiente');
});

it('rechaza confirmar una cita pendiente que ya tiene atención', function (): void {
    $cita = CitaFactory::new()->programadaPara(now()->addMinutes(10))->create();
    AtencionFactory::new()->create(['cita_id' => $cita->id]);

    $this->actingAs($this->recepcionista)
        ->patch(route('portal.citas.confirmar', $cita))
        ->assertSessionHasErrors(['cita' => 'La cita ya tiene una atención registrada.']);

    expect($cita->fresh()->estado)->toBe('pendiente');
});

it('muestra la acción Confirmar solo en las citas pendientes futuras', function (): void {
    $pendiente = CitaFactory::new()->programadaPara(CarbonImmutable::parse('2026-11-26 10:00'))->create();
    $confirmada = CitaFactory::new()->confirmada()->programadaPara(CarbonImmutable::parse('2026-11-26 12:00'))->create();

    $this->actingAs($this->recepcionista)
        ->get(route('portal.citas.index'))
        ->assertOk()
        ->assertSee(route('portal.citas.confirmar', $pendiente), false)
        ->assertSee('data-confirmacion="¿Confirmar la cita '.$pendiente->folio.' con el cliente?"', false)
        ->assertDontSee(route('portal.citas.confirmar', $confirmada), false)
        ->assertSee('Confirmada');
});
