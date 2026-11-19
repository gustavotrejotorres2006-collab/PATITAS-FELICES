<?php

/**
 * Operación 24 horas (L-4): con `clinica.opera_24_horas` activo,
 * `DisponibilidadAgendaService` divide el intervalo por día natural y exige que
 * cada tramo quepa en una franja activa de su propio día; una franja que termina
 * a las 23:59 cuenta hasta las 24:00 y un fin exacto a las 00:00 no genera tramo
 * en el día siguiente. Con la opción apagada, la cita debe iniciar y terminar el
 * mismo día dentro de una franja. El recargo ×1.3 fuera de 08:00–20:00 se
 * mantiene en ambos modos.
 *
 * Fechas de referencia: 2026-12-01 es martes (ISO 2), 2026-12-02 miércoles (ISO 3)
 * y 2026-12-03 jueves (ISO 4).
 */

use App\Models\Cita;
use App\Models\Profesional;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\HorarioProfesionalFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const CLINICA24_FUERA_DE_JORNADA = 'El horario solicitado está fuera de la jornada del profesional.';

/**
 * Crea un profesional activo con una franja activa por cada `[día ISO, inicio, fin]`.
 *
 * @param  list<array{0: int, 1: string, 2: string}>  $franjas
 */
function clinica24Profesional(array $franjas): Profesional
{
    $profesional = ProfesionalFactory::new()->create();

    foreach ($franjas as [$dia, $inicio, $fin]) {
        HorarioProfesionalFactory::new()->dia($dia)->entre($inicio, $fin)
            ->create(['profesional_id' => $profesional->id]);
    }

    return $profesional;
}

/**
 * Agenda con `CitaService::schedule()` una cita de un servicio de precio 100.00 y la duración indicada.
 */
function clinica24Programar(Profesional $profesional, string $inicio, int $duracion): Cita
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $profesional,
        new Collection([ServicioFactory::new()->duracion($duracion)->create(['precio' => '100.00'])]),
        CarbonImmutable::parse($inicio),
        false,
        null,
        ProfesionalFactory::new()->veterinario()->create()->user_id,
    );
}

/**
 * Ejecuta la acción y devuelve los errores de validación que lanza (vacío si no lanza).
 *
 * @return array<string, list<string>>
 */
function clinica24Errores(Closure $accion): array
{
    try {
        $accion();
    } catch (ValidationException $excepcion) {
        return $excepcion->errors();
    }

    return [];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

describe('modo 24 horas activo', function (): void {
    beforeEach(function (): void {
        config(['clinica.opera_24_horas' => true]);
    });

    it('acepta la cita que cruza la medianoche enlazando la franja de 23:59 con la del día siguiente', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59'], [3, '00:00', '08:00']]);

        $cita = clinica24Programar($profesional, '2026-12-01 23:30', 60);

        expect($cita->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 23:30')
            ->and($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-02 00:30');
        $this->assertDatabaseCount('citas', 1);
    });

    it('rechaza la cita que cruza la medianoche si el día siguiente no tiene franja', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 60)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('rechaza la cita si el tramo del día siguiente excede su franja', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59'], [3, '00:00', '00:15']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 60)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('rechaza la cita que cruza la medianoche si la franja del día termina antes de las 23:59', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:58'], [3, '00:00', '08:00']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 60)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('acepta la cita que termina exactamente a las 00:00 sin exigir franja del día siguiente', function (): void {
        $profesional = clinica24Profesional([[2, '00:00', '23:59']]);

        $cita = clinica24Programar($profesional, '2026-12-01 23:30', 30);

        expect($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-02 00:00');
        $this->assertDatabaseCount('citas', 1);
    });

    it('exige franjas completas de 00:00 a 23:59 en los días intermedios', function (string $finMiercoles, bool $aceptada): void {
        $profesional = clinica24Profesional([
            [2, '20:00', '23:59'],
            [3, '00:00', $finMiercoles],
            [4, '00:00', '08:00'],
        ]);

        $errores = clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:00', 1530));

        expect($errores)->toBe($aceptada ? [] : ['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', $aceptada ? 1 : 0);
    })->with([
        'día intermedio completo' => ['23:59', true],
        'día intermedio incompleto' => ['20:00', false],
    ]);

    it('rechaza la cita de varios días si el día intermedio no tiene franja', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59'], [4, '00:00', '08:00']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:00', 1530)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('valida las citas del mismo día igual que sin operación 24 horas', function (string $inicio, bool $aceptada): void {
        $profesional = clinica24Profesional([[2, '09:00', '18:00']]);

        $errores = clinica24Errores(fn () => clinica24Programar($profesional, $inicio, 30));

        expect($errores)->toBe($aceptada ? [] : ['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', $aceptada ? 1 : 0);
    })->with([
        'dentro de la franja' => ['2026-12-01 10:00', true],
        'termina en el límite' => ['2026-12-01 17:30', true],
        'excede el fin de la franja' => ['2026-12-01 17:45', false],
        'inicia antes de la franja' => ['2026-12-01 08:45', false],
    ]);

    it('no restringe la jornada del profesional sin horarios', function (): void {
        $cita = clinica24Programar(ProfesionalFactory::new()->create(), '2026-12-01 23:30', 60);

        expect($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-02 00:30');
        $this->assertDatabaseCount('citas', 1);
    });

    it('mantiene el recargo fuera de 08:00–20:00', function (string $inicio, int $duracion, string $precioEsperado): void {
        $profesional = clinica24Profesional([[2, '00:00', '23:59'], [3, '00:00', '08:00']]);

        $cita = clinica24Programar($profesional, $inicio, $duracion);

        $this->assertDatabaseHas('cita_servicios', [
            'cita_id' => $cita->id,
            'precio' => $precioEsperado,
        ]);
    })->with([
        'cruce de medianoche con recargo' => ['2026-12-01 23:30', 60, '130.00'],
        'madrugada con recargo' => ['2026-12-01 03:00', 30, '130.00'],
        'horario diurno sin recargo' => ['2026-12-01 10:00', 30, '100.00'],
    ]);
});

describe('modo 24 horas apagado', function (): void {
    beforeEach(function (): void {
        config(['clinica.opera_24_horas' => false]);
    });

    it('rechaza la cita que cruza la medianoche aunque existan las franjas de ambos días', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59'], [3, '00:00', '08:00']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 60)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('no extiende hasta las 24:00 la franja que termina a las 23:59', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 30)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
        $this->assertDatabaseCount('citas', 0);
    });

    it('acepta la cita que termina exactamente a las 23:59', function (): void {
        $profesional = clinica24Profesional([[2, '20:00', '23:59']]);

        $cita = clinica24Programar($profesional, '2026-12-01 23:29', 30);

        expect($cita->fin->format('Y-m-d H:i'))->toBe('2026-12-01 23:59');
        $this->assertDatabaseCount('citas', 1);
    });

    it('usa el modo apagado cuando la configuración no se define', function (): void {
        config(['clinica' => []]);
        $profesional = clinica24Profesional([[2, '20:00', '23:59'], [3, '00:00', '08:00']]);

        expect(clinica24Errores(fn () => clinica24Programar($profesional, '2026-12-01 23:30', 60)))
            ->toBe(['inicio' => [CLINICA24_FUERA_DE_JORNADA]]);
    });
});
