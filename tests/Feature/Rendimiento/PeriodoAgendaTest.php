<?php

/**
 * Periodo predeterminado de la agenda en `CitaController::index`.
 *
 * - Sin parámetros: citas con `inicio >= hoy 00:00`, orden `inicio` asc.
 * - `?periodo=anteriores`: citas con `inicio < hoy 00:00`, orden `inicio` desc.
 * - `?fecha=` prevalece sobre `periodo`.
 * - La vista marca el periodo activo con `aria-current="page"`, muestra un texto
 *   de vacío por periodo y la paginación conserva `periodo`.
 */

use App\Models\Cita;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 08:00:00'));
    $this->actingAs(UserFactory::new()->recepcionista()->create());
});

/**
 * Crea una cita pendiente que inicia en el instante indicado.
 *
 * @param  array<string, mixed>  $atributos
 */
function periodoAgendaCita(string $inicio, array $atributos = []): Cita
{
    return CitaFactory::new()
        ->conServicio()
        ->programadaPara(CarbonImmutable::parse($inicio))
        ->create($atributos);
}

/**
 * IDs de las citas paginadas que recibe la vista, en su orden.
 *
 * @return list<int>
 */
function periodoAgendaIds(LengthAwarePaginator $citas): array
{
    return collect($citas->items())->pluck('id')->all();
}

/**
 * Etiquetas de las opciones del control de periodo marcadas con `aria-current="page"`.
 *
 * @return list<string>
 */
function periodoAgendaActivos(TestResponse $response): array
{
    $documento = new DOMDocument;
    libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    libxml_clear_errors();
    $enlaces = (new DOMXPath($documento))
        ->query('//nav[@aria-label="Periodo de la agenda"]//a[@aria-current="page"]');

    return collect(iterator_to_array($enlaces))
        ->map(fn (DOMElement $enlace): string => trim($enlace->textContent))
        ->values()
        ->all();
}

it('muestra por defecto las citas desde hoy en orden cronológico y oculta las de ayer', function (): void {
    periodoAgendaCita('2026-11-30 23:59:59');
    $manana = periodoAgendaCita('2026-12-02 09:00:00');
    $inicioDeHoy = periodoAgendaCita('2026-12-01 00:00:00');
    $hoyMasTarde = periodoAgendaCita('2026-12-01 18:00:00');

    $response = $this->get(route('portal.citas.index'))
        ->assertOk()
        ->assertViewHas('periodo', null)
        ->assertViewHas('citas', fn (LengthAwarePaginator $citas): bool => periodoAgendaIds($citas) === [
            $inicioDeHoy->id,
            $hoyMasTarde->id,
            $manana->id,
        ]);

    expect(periodoAgendaActivos($response))->toBe(['Próximas']);
});

it('muestra con periodo anteriores solo las citas previas a hoy, de la más reciente a la más antigua', function (): void {
    periodoAgendaCita('2026-12-01 00:00:00');
    $antigua = periodoAgendaCita('2026-11-20 10:00:00');
    $ultimoSegundoDeAyer = periodoAgendaCita('2026-11-30 23:59:59');
    $mismaHoraNormal = periodoAgendaCita('2026-11-25 10:00:00');
    $mismaHoraUrgente = periodoAgendaCita('2026-11-25 10:00:00', ['urgente' => true]);

    $response = $this->get(route('portal.citas.index', ['periodo' => 'anteriores']))
        ->assertOk()
        ->assertViewHas('periodo', 'anteriores')
        ->assertViewHas('citas', fn (LengthAwarePaginator $citas): bool => periodoAgendaIds($citas) === [
            $ultimoSegundoDeAyer->id,
            $mismaHoraUrgente->id,
            $mismaHoraNormal->id,
            $antigua->id,
        ]);

    expect(periodoAgendaActivos($response))->toBe(['Anteriores']);
});

it('rechaza un periodo desconocido', function (): void {
    $this->from(route('portal.citas.index'))
        ->get(route('portal.citas.index', ['periodo' => 'otro']))
        ->assertRedirect(route('portal.citas.index'))
        ->assertSessionHasErrors('periodo');
});

it('prioriza la fecha filtrada sobre el periodo y no marca ningún periodo', function (): void {
    $ayerTarde = periodoAgendaCita('2026-11-30 18:00:00');
    $ayerTemprano = periodoAgendaCita('2026-11-30 09:00:00');
    periodoAgendaCita('2026-11-29 10:00:00');
    periodoAgendaCita('2026-12-01 10:00:00');

    $response = $this->get(route('portal.citas.index', ['fecha' => '2026-11-30', 'periodo' => 'anteriores']))
        ->assertOk()
        ->assertViewHas('periodo', null)
        ->assertViewHas('citas', fn (LengthAwarePaginator $citas): bool => periodoAgendaIds($citas) === [
            $ayerTemprano->id,
            $ayerTarde->id,
        ]);

    expect(periodoAgendaActivos($response))->toBe([]);
});

it('muestra el texto de vacío genérico cuando la fecha filtrada no tiene citas', function (): void {
    periodoAgendaCita('2026-11-30 10:00:00');
    periodoAgendaCita('2026-12-02 10:00:00');

    $this->get(route('portal.citas.index', ['fecha' => '2026-12-05', 'periodo' => 'anteriores']))
        ->assertOk()
        ->assertSee('No hay citas para mostrar')
        ->assertDontSee('No hay citas próximas')
        ->assertDontSee('No hay citas anteriores');
});

it('indica que no hay citas próximas aunque existan citas pasadas', function (): void {
    periodoAgendaCita('2026-11-30 10:00:00');

    $this->get(route('portal.citas.index'))
        ->assertOk()
        ->assertSee('No hay citas próximas')
        ->assertDontSee('No hay citas para mostrar');
});

it('indica que no hay citas anteriores aunque existan citas futuras', function (): void {
    periodoAgendaCita('2026-12-01 00:00:00');

    $this->get(route('portal.citas.index', ['periodo' => 'anteriores']))
        ->assertOk()
        ->assertSee('No hay citas anteriores')
        ->assertDontSee('No hay citas próximas');
});

it('conserva el periodo en los enlaces de paginación', function (): void {
    foreach (range(1, 16) as $dia) {
        periodoAgendaCita(CarbonImmutable::parse('2026-11-30 10:00:00')->subDays($dia)->toDateTimeString());
    }

    $this->get(route('portal.citas.index', ['periodo' => 'anteriores']))
        ->assertOk()
        ->assertViewHas('citas', fn (LengthAwarePaginator $citas): bool => $citas->total() === 16 && $citas->count() === 15)
        ->assertSee(route('portal.citas.index', ['periodo' => 'anteriores', 'page' => 2]));
});
