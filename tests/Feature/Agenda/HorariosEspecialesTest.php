<?php

/**
 * Casos especiales de la consulta de horarios disponibles
 * (`GET portal.citas.horarios-disponibles`, `CitaService::horariosDisponibles()`)
 * y su coherencia con el registro (`POST portal.citas.store`, `CitaService::schedule()`).
 *
 * Complementa `HorariosDisponiblesTest` con: operación 24 horas con jornadas que
 * cruzan la medianoche, bordes de la jornada, bloqueos que cruzan la medianoche,
 * citas existentes de varios estados, horas pasadas y duraciones distintas.
 * En cada caso, una hora ofrecida debe poder agendarse y una excluida debe
 * rechazarse sin crear filas.
 *
 * Fechas de referencia: hoy es miércoles 2026-11-25 (ISO 3); la fecha consultada
 * por defecto es el jueves 2026-11-26 (ISO 4) y el día siguiente el viernes
 * 2026-11-27 (ISO 5).
 */

use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\HorarioProfesionalFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Fecha consultada por defecto (jueves, ISO 4).
 */
const ESPECIALES_FECHA = '2026-11-26';

/**
 * Día siguiente a la fecha consultada (viernes, ISO 5).
 */
const ESPECIALES_DIA_SIGUIENTE = '2026-11-27';

/**
 * Crea un profesional activo con una franja activa por cada `[día ISO, inicio, fin]`.
 *
 * @param  list<array{0: int, 1: string, 2: string}>  $franjas
 */
function especialesProfesional(array $franjas): Profesional
{
    $profesional = ProfesionalFactory::new()->create();

    foreach ($franjas as [$dia, $inicio, $fin]) {
        HorarioProfesionalFactory::new()->dia($dia)->entre($inicio, $fin)
            ->create(['profesional_id' => $profesional->id]);
    }

    return $profesional;
}

/**
 * Crea un servicio activo (no quirúrgico) por cada duración indicada.
 *
 * @param  list<int>  $duraciones
 * @return list<Servicio>
 */
function especialesServicios(array $duraciones): array
{
    return array_map(
        fn (int $minutos): Servicio => ServicioFactory::new()->duracion($minutos)->create(),
        $duraciones,
    );
}

/**
 * Horarios que devuelve la consulta como recepcionista.
 *
 * @param  list<Servicio>  $servicios
 * @return list<string>
 */
function especialesConsultar(Profesional $profesional, array $servicios, string $fecha = ESPECIALES_FECHA): array
{
    return test()->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.horarios-disponibles', [
            'profesional_id' => $profesional->id,
            'fecha' => $fecha,
            'servicios' => array_map(fn (Servicio $servicio): int => $servicio->id, $servicios),
        ]))
        ->assertOk()
        ->json('data.horarios');
}

/**
 * Registra con `portal.citas.store` una cita para una mascota nueva (sin otras
 * citas) a la fecha y hora `Y-m-d H:i` indicadas.
 *
 * @param  list<Servicio>  $servicios
 */
function especialesAgendar(Profesional $profesional, array $servicios, string $fechaHora): TestResponse
{
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();

    return test()->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => $profesional->id,
            'servicios' => array_map(fn (Servicio $servicio): int => $servicio->id, $servicios),
            'inicio' => str_replace(' ', 'T', $fechaHora),
        ]);
}

/**
 * Comprueba que la hora se agenda y que la cita queda persistida con el
 * inicio y el fin (`Y-m-d H:i`) esperados.
 *
 * @param  list<Servicio>  $servicios
 */
function especialesAgendaConExito(Profesional $profesional, array $servicios, string $inicio, string $finEsperado): void
{
    especialesAgendar($profesional, $servicios, $inicio)
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'));

    test()->assertDatabaseHas('citas', [
        'profesional_id' => $profesional->id,
        'inicio' => $inicio.':00',
        'fin' => $finEsperado.':00',
        'estado' => 'pendiente',
    ]);
}

/**
 * Comprueba que la hora se rechaza con un error de validación del campo
 * indicado y que no se crea ninguna cita.
 *
 * @param  list<Servicio>  $servicios
 */
function especialesAgendaRechazada(Profesional $profesional, array $servicios, string $inicio, string $campo = 'inicio'): void
{
    $citasAntes = DB::table('citas')->count();

    especialesAgendar($profesional, $servicios, $inicio)
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors($campo);

    test()->assertDatabaseCount('citas', $citasAntes);
}

/**
 * Lista de horas `H:i` cada 30 minutos entre `$desde` y `$hasta` (ambas incluidas).
 *
 * @return list<string>
 */
function especialesRango(string $desde, string $hasta): array
{
    $horas = [];

    for ($hora = CarbonImmutable::parse(ESPECIALES_FECHA.' '.$desde); $hora->lte(CarbonImmutable::parse(ESPECIALES_FECHA.' '.$hasta)); $hora = $hora->addMinutes(30)) {
        $horas[] = $hora->format('H:i');
    }

    return $horas;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

describe('jornadas que cruzan la medianoche', function (): void {
    it('con la clínica 24 horas ofrece y agenda a las 23:30 un servicio de 60 minutos', function (): void {
        config(['clinica.opera_24_horas' => true]);
        $profesional = especialesProfesional([[4, '20:00', '23:59'], [5, '00:00', '08:00']]);
        $servicios = especialesServicios([60]);

        expect(especialesConsultar($profesional, $servicios))->toBe(especialesRango('20:00', '23:30'))
            ->and(especialesConsultar($profesional, $servicios, ESPECIALES_DIA_SIGUIENTE))->toBe(especialesRango('00:00', '07:00'));

        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 23:30', ESPECIALES_DIA_SIGUIENTE.' 00:30');
    });

    it('con la clínica 24 horas rechaza la hora que excede la franja del día siguiente', function (): void {
        config(['clinica.opera_24_horas' => true]);
        $profesional = especialesProfesional([[4, '20:00', '23:59'], [5, '00:00', '00:15']]);
        $servicios = especialesServicios([60]);

        // 23:00-24:00 cabe en la franja del jueves; 23:30-00:30 excede la del viernes.
        expect(especialesConsultar($profesional, $servicios))->toBe(especialesRango('20:00', '23:00'));

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 23:30');
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 23:00', ESPECIALES_DIA_SIGUIENTE.' 00:00');
    });

    it('sin la clínica 24 horas no ofrece ni agenda la hora que cruza la medianoche', function (): void {
        config(['clinica.opera_24_horas' => false]);
        $profesional = especialesProfesional([[4, '20:00', '23:59'], [5, '00:00', '08:00']]);
        $servicios = especialesServicios([60]);

        // 22:30-23:30 es el último intervalo que termina el mismo día dentro de la franja.
        expect(especialesConsultar($profesional, $servicios))->toBe(especialesRango('20:00', '22:30'));

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 23:30');
        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 23:00');
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 22:30', ESPECIALES_FECHA.' 23:30');
    });
});

describe('bordes de la jornada', function (): void {
    it('ofrece desde el inicio de la jornada hasta el último inicio que cabe completo', function (array $duraciones, array $esperados, string $ultimo, string $finDelUltimo, string $siguiente): void {
        $profesional = especialesProfesional([[4, '09:00', '13:00']]);
        $servicios = especialesServicios($duraciones);

        expect(especialesConsultar($profesional, $servicios))->toBe($esperados);

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 08:30');
        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' '.$siguiente);
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' '.$ultimo, ESPECIALES_FECHA.' '.$finDelUltimo);
    })->with([
        '30 minutos' => [[30], especialesRango('09:00', '12:30'), '12:30', '13:00', '13:00'],
        '45 minutos' => [[45], especialesRango('09:00', '12:00'), '12:00', '12:45', '12:30'],
        '60 minutos' => [[60], especialesRango('09:00', '12:00'), '12:00', '13:00', '12:30'],
        '90 minutos' => [[90], especialesRango('09:00', '11:30'), '11:30', '13:00', '12:00'],
        '30 + 45 minutos' => [[30, 45], especialesRango('09:00', '11:30'), '11:30', '12:45', '12:00'],
        '60 + 60 minutos' => [[60, 60], especialesRango('09:00', '11:00'), '11:00', '13:00', '11:30'],
    ]);

    it('ofrece el primer inicio de la jornada y lo agenda', function (): void {
        $profesional = especialesProfesional([[4, '09:00', '13:00']]);
        $servicios = especialesServicios([30]);

        expect(especialesConsultar($profesional, $servicios))->toContain('09:00')->not->toContain('08:30', '13:00');

        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 09:00', ESPECIALES_FECHA.' 09:30');
    });
});

describe('bloqueos que cruzan la medianoche', function (): void {
    it('excluye las horas afectadas en ambos días', function (Closure $bloqueo): void {
        config(['clinica.opera_24_horas' => false]);
        $profesional = especialesProfesional([[4, '18:00', '23:59'], [5, '00:00', '06:00']]);
        $bloqueo($profesional)
            ->entre(CarbonImmutable::parse(ESPECIALES_FECHA.' 22:00'), CarbonImmutable::parse(ESPECIALES_DIA_SIGUIENTE.' 02:00'))
            ->create();
        $servicios = especialesServicios([30]);

        // 21:30-22:00 y 02:00-02:30 solo tocan los bordes del bloqueo.
        expect(especialesConsultar($profesional, $servicios))->toBe(especialesRango('18:00', '21:30'))
            ->and(especialesConsultar($profesional, $servicios, ESPECIALES_DIA_SIGUIENTE))->toBe(especialesRango('02:00', '05:30'));

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 22:00');
        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_DIA_SIGUIENTE.' 01:30');
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 21:30', ESPECIALES_FECHA.' 22:00');
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_DIA_SIGUIENTE.' 02:00', ESPECIALES_DIA_SIGUIENTE.' 02:30');
    })->with([
        'bloqueo del profesional' => [fn (Profesional $profesional): BloqueoAgendaFactory => BloqueoAgendaFactory::new()->paraProfesional($profesional)],
        'cierre de la clínica' => [fn (Profesional $profesional): BloqueoAgendaFactory => BloqueoAgendaFactory::new()->global()],
    ]);

    it('ignora el bloqueo nocturno de otro profesional', function (): void {
        $profesional = especialesProfesional([[4, '18:00', '23:59']]);
        BloqueoAgendaFactory::new()
            ->entre(CarbonImmutable::parse(ESPECIALES_FECHA.' 22:00'), CarbonImmutable::parse(ESPECIALES_DIA_SIGUIENTE.' 02:00'))
            ->create();

        expect(especialesConsultar($profesional, especialesServicios([30])))->toBe(especialesRango('18:00', '23:00'));
    });
});

describe('citas existentes', function (): void {
    it('excluye la separación con citas activas y no con las canceladas', function (): void {
        $profesional = especialesProfesional([[4, '09:00', '14:00']]);
        CitaFactory::new()->confirmada()
            ->programadaPara(CarbonImmutable::parse(ESPECIALES_FECHA.' 09:30'), 60)
            ->create(['profesional_id' => $profesional->id]);
        CitaFactory::new()->cancelada()
            ->programadaPara(CarbonImmutable::parse(ESPECIALES_FECHA.' 11:30'))
            ->create(['profesional_id' => $profesional->id]);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse(ESPECIALES_FECHA.' 13:00'))
            ->create(['profesional_id' => $profesional->id]);
        $servicios = especialesServicios([30]);

        // Confirmada 09:30-10:30 y pendiente 13:00-13:30, ambas con 30 min de separación.
        expect(especialesConsultar($profesional, $servicios))->toBe(['11:00', '11:30', '12:00']);

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 10:30');
        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' 12:30');
        especialesAgendaConExito($profesional, $servicios, ESPECIALES_FECHA.' 11:30', ESPECIALES_FECHA.' 12:00');
    });

    it('ajusta la separación con una cita existente según la duración total de los servicios', function (array $duraciones, array $esperados, string $excluida): void {
        $profesional = especialesProfesional([[4, '09:00', '13:00']]);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse(ESPECIALES_FECHA.' 11:00'))
            ->create(['profesional_id' => $profesional->id]);
        $servicios = especialesServicios($duraciones);

        expect(especialesConsultar($profesional, $servicios))->toBe($esperados);

        especialesAgendaRechazada($profesional, $servicios, ESPECIALES_FECHA.' '.$excluida);

        $primero = CarbonImmutable::parse(ESPECIALES_FECHA.' '.$esperados[0]);
        especialesAgendaConExito(
            $profesional,
            $servicios,
            $primero->format('Y-m-d H:i'),
            $primero->addMinutes(array_sum($duraciones))->format('Y-m-d H:i'),
        );
    })->with([
        // Cita existente 11:00-11:30: el intervalo nuevo debe terminar a las 10:30 o empezar a las 12:00.
        '30 minutos' => [[30], ['09:00', '09:30', '10:00', '12:00', '12:30'], '10:30'],
        '45 minutos' => [[45], ['09:00', '09:30', '12:00'], '10:00'],
        '60 minutos' => [[60], ['09:00', '09:30', '12:00'], '10:00'],
        '90 minutos' => [[90], ['09:00'], '09:30'],
        '45 + 45 minutos' => [[45, 45], ['09:00'], '12:00'],
    ]);
});

describe('horas pasadas', function (): void {
    it('no ofrece ni agenda las horas anteriores al momento actual', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 10:10:00'));
        $profesional = especialesProfesional([[3, '09:00', '12:00']]);
        $servicios = especialesServicios([30]);

        expect(especialesConsultar($profesional, $servicios, '2026-11-25'))->toBe(['10:30', '11:00', '11:30']);

        especialesAgendaRechazada($profesional, $servicios, '2026-11-25 10:00');
        especialesAgendaConExito($profesional, $servicios, '2026-11-25 10:30', '2026-11-25 11:00');
    });

    it('trata igual el inicio que coincide con el momento actual', function (string $ahora, bool $disponible): void {
        $this->travelTo(CarbonImmutable::parse('2026-11-25 '.$ahora));
        $profesional = especialesProfesional([[3, '09:00', '12:00']]);
        $servicios = especialesServicios([30]);

        expect(in_array('10:30', especialesConsultar($profesional, $servicios, '2026-11-25'), true))->toBe($disponible);

        if ($disponible) {
            especialesAgendaConExito($profesional, $servicios, '2026-11-25 10:30', '2026-11-25 11:00');
        } else {
            especialesAgendaRechazada($profesional, $servicios, '2026-11-25 10:30');
        }
    })->with([
        'exactamente a las 10:30:00' => ['10:30:00', true],
        'a las 10:30:30' => ['10:30:30', false],
    ]);

    it('rechaza con 422 la consulta de ayer y no agenda en esa fecha', function (): void {
        $profesional = especialesProfesional([[2, '09:00', '12:00']]);
        $servicios = especialesServicios([30]);

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->getJson(route('portal.citas.horarios-disponibles', [
                'profesional_id' => $profesional->id,
                'fecha' => '2026-11-24',
                'servicios' => [$servicios[0]->id],
            ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['fecha' => 'La fecha de la cita debe ser hoy o posterior.']);

        especialesAgendaRechazada($profesional, $servicios, '2026-11-24 10:00');
    });
});
