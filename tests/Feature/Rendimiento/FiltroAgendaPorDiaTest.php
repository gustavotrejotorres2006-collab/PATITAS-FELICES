<?php

/**
 * Regresión de U3 en `CitaController::index`: el filtro `?fecha=Y-m-d` usa el rango
 * semiabierto [00:00:00 del día, 00:00:00 del día siguiente) en lugar de
 * `whereDate`, y la carga ansiosa ya no incluye `servicios.categoria`.
 *
 * Verifica los bordes del día filtrado, que el listado sin filtro conserva el orden
 * `inicio` asc, `urgente` desc, `id` asc, que el precio del pivote sigue visible y
 * que ambos roles con acceso a la agenda obtienen el mismo resultado.
 */

use App\Models\Cita;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const FILTRO_AGENDA_DIA = '2026-12-03';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00'));
});

/**
 * Crea una cita pendiente que inicia en el instante indicado.
 *
 * @param  array<string, mixed>  $atributos
 */
function filtroAgendaCita(string $inicio, array $atributos = []): Cita
{
    return CitaFactory::new()
        ->conServicio()
        ->programadaPara(CarbonImmutable::parse($inicio))
        ->create($atributos);
}

/**
 * Citas en los bordes del día filtrado (y del anterior y el siguiente).
 *
 * @return array{anterior: Cita, inicioDelDia: Cita, finDelDia: Cita, ultimoSegundo: Cita, siguiente: Cita}
 */
function filtroAgendaBordes(): array
{
    return [
        'siguiente' => filtroAgendaCita('2026-12-04 00:00:00'),
        'finDelDia' => filtroAgendaCita(FILTRO_AGENDA_DIA.' 23:59:00'),
        'anterior' => filtroAgendaCita('2026-12-02 23:59:59'),
        'ultimoSegundo' => filtroAgendaCita(FILTRO_AGENDA_DIA.' 23:59:59'),
        'inicioDelDia' => filtroAgendaCita(FILTRO_AGENDA_DIA.' 00:00:00'),
    ];
}

/**
 * Usuario con acceso a la agenda según el rol indicado.
 */
function filtroAgendaUsuario(string $rol): User
{
    return $rol === 'Administrador'
        ? UserFactory::new()->administrador()->create()
        : UserFactory::new()->recepcionista()->create();
}

/**
 * IDs de las citas paginadas que recibe la vista, en su orden.
 *
 * @return list<int>
 */
function filtroAgendaIds(LengthAwarePaginator $citas): array
{
    return collect($citas->items())->pluck('id')->all();
}

it('muestra solo las citas cuyo inicio cae dentro del día filtrado', function (string $rol): void {
    $citas = filtroAgendaBordes();

    $this->actingAs(filtroAgendaUsuario($rol))
        ->get(route('portal.citas.index', ['fecha' => FILTRO_AGENDA_DIA]))
        ->assertOk()
        ->assertViewHas('fecha', FILTRO_AGENDA_DIA)
        ->assertViewHas('citas', fn (LengthAwarePaginator $paginadas): bool => filtroAgendaIds($paginadas) === [
            $citas['inicioDelDia']->id,
            $citas['finDelDia']->id,
            $citas['ultimoSegundo']->id,
        ] && $paginadas->total() === 3);
})->with(['Administrador', 'Recepcionista']);

it('muestra todas las citas sin filtro ordenadas por inicio, urgencia descendente e id', function (string $rol): void {
    $citas = filtroAgendaBordes();
    $mismaHoraNormal = filtroAgendaCita(FILTRO_AGENDA_DIA.' 10:00:00');
    $mismaHoraUrgente = filtroAgendaCita(FILTRO_AGENDA_DIA.' 10:00:00', ['urgente' => true]);
    $mismaHoraNormalPosterior = filtroAgendaCita(FILTRO_AGENDA_DIA.' 10:00:00');

    $this->actingAs(filtroAgendaUsuario($rol))
        ->get(route('portal.citas.index'))
        ->assertOk()
        ->assertViewHas('fecha', '')
        ->assertViewHas('citas', fn (LengthAwarePaginator $paginadas): bool => filtroAgendaIds($paginadas) === [
            $citas['anterior']->id,
            $citas['inicioDelDia']->id,
            $mismaHoraUrgente->id,
            $mismaHoraNormal->id,
            $mismaHoraNormalPosterior->id,
            $citas['finDelDia']->id,
            $citas['ultimoSegundo']->id,
            $citas['siguiente']->id,
        ]);
})->with(['Administrador', 'Recepcionista']);

it('muestra el nombre y el precio pactado de los servicios sin cargar su categoría', function (string $rol): void {
    $servicio = ServicioFactory::new()->create(['nombre' => 'Consulta dermatológica', 'precio' => '350.00']);
    $cita = CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(FILTRO_AGENDA_DIA.' 11:00:00'))
        ->create();
    $cita->servicios()->attach($servicio->id, ['precio' => '412.50', 'duracion_minutos' => 30]);

    $this->actingAs(filtroAgendaUsuario($rol))
        ->get(route('portal.citas.index', ['fecha' => FILTRO_AGENDA_DIA]))
        ->assertOk()
        ->assertSee('Consulta dermatológica')
        ->assertSee('$412.50')
        ->assertDontSee('$350.00')
        ->assertViewHas('citas', fn (LengthAwarePaginator $paginadas): bool => ! $paginadas->first()->servicios->first()->relationLoaded('categoria'));
})->with(['Administrador', 'Recepcionista']);

it('rechaza una fecha de filtro inexistente sin desbordarla al mes siguiente', function (): void {
    filtroAgendaCita('2026-03-02 10:00:00');

    $this->actingAs(filtroAgendaUsuario('Administrador'))
        ->from(route('portal.citas.index'))
        ->get(route('portal.citas.index', ['fecha' => '2026-02-30']))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHasErrors('fecha');
});
