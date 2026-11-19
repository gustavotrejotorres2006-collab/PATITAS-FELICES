<?php

/**
 * Atención anticipada de citas (R5): una cita solo puede atenderse a partir de
 * `Cita::MINUTOS_ANTICIPACION_ATENCION` (15) minutos antes de su inicio.
 * `AtencionController::create()` redirige a la agenda clínica con el error en
 * `cita` y `ClinicaService::recordAppointment()` rechaza el registro; las reglas
 * de acceso existentes (404) se evalúan antes.
 *
 * Todas las citas inician el 1 de diciembre de 2026 a las 10:00, atendibles desde las 09:45.
 */

use App\Models\Cita;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

const ANTICIPADA_ERROR = 'La cita podrá atenderse a partir del 01/12/2026 09:45.';

/**
 * Crea una cita pendiente de 10:00 a 10:30 del 1 de diciembre para el profesional.
 */
function anticipadaCitaDe(Profesional $profesional, ?CitaFactory $factory = null): Cita
{
    return ($factory ?? CitaFactory::new())
        ->programadaPara(CarbonImmutable::parse('2026-12-01 10:00'))
        ->create(['profesional_id' => $profesional->id]);
}

/**
 * Datos mínimos válidos del formulario de atención, fechados en el momento actual.
 *
 * @return array<string, string>
 */
function anticipadaDatosAtencion(): array
{
    return [
        'fecha_atencion' => now()->format('Y-m-d\TH:i'),
        'diagnostico' => 'Sano',
        'nota' => 'Sin hallazgos.',
    ];
}

describe('formulario de atención', function (): void {
    it('redirige a la agenda clínica con la hora a partir de la cual podrá atenderse', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:44:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.create', $cita))
            ->assertRedirect(route('portal.atenciones.index'))
            ->assertSessionHasErrors(['cita' => ANTICIPADA_ERROR]);
    });

    it('muestra el formulario exactamente 15 minutos antes del inicio', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:45:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.create', $cita))
            ->assertOk();
    });
});

describe('agenda clínica', function (): void {
    it('muestra desde cuándo podrá atenderse la cita sin enlazar al formulario', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:44:59'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.index'))
            ->assertOk()
            ->assertSee('Disponible desde 01/12/2026 09:45')
            ->assertDontSee(route('portal.atenciones.create', $cita), false);
    });

    it('enlaza al formulario cuando la cita está dentro de la ventana de atención', function (string $ahora): void {
        $this->travelTo(CarbonImmutable::parse($ahora));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.index'))
            ->assertOk()
            ->assertSee(route('portal.atenciones.create', $cita), false)
            ->assertDontSee('Disponible desde');
    })->with([
        'exactamente 15 minutos antes' => ['2026-12-01 09:45:00'],
        'con la cita en curso' => ['2026-12-01 10:10:00'],
    ]);

    it('muestra en la alerta el error de la redirección por atención anticipada', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:44:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->followingRedirects()
            ->get(route('portal.atenciones.create', $cita))
            ->assertOk()
            ->assertSeeInOrder(['role="alert"', '<li>'.ANTICIPADA_ERROR.'</li>'], false)
            ->assertSee('Disponible desde 01/12/2026 09:45');
    });
});

describe('registro de la atención', function (): void {
    it('rechaza registrar la atención antes de tiempo sin crearla', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:44:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->from(route('portal.atenciones.create', $cita))
            ->post(route('portal.atenciones.store', $cita), anticipadaDatosAtencion())
            ->assertRedirect(route('portal.atenciones.create', $cita))
            ->assertSessionHasErrors(['cita' => ANTICIPADA_ERROR]);

        $this->assertDatabaseCount('atenciones', 0);
        expect($cita->fresh()->estado)->toBe('pendiente');
    });

    it('registra la atención exactamente 15 minutos antes del inicio', function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:45:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = anticipadaCitaDe($profesional);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.store', $cita), anticipadaDatosAtencion())
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('atenciones', ['cita_id' => $cita->id]);
        expect($cita->fresh()->estado)->toBe('completada');
    });
});

describe('reglas de acceso previas', function (): void {
    dataset('citas no atendibles', [
        'cita de otro profesional' => [fn (Profesional $profesional): Cita => anticipadaCitaDe(ProfesionalFactory::new()->veterinario()->create())],
        'cita cancelada' => [fn (Profesional $profesional): Cita => anticipadaCitaDe($profesional, CitaFactory::new()->cancelada())],
        'cita completada' => [fn (Profesional $profesional): Cita => anticipadaCitaDe($profesional, CitaFactory::new()->completada())],
        'cita pendiente con atención registrada' => [function (Profesional $profesional): Cita {
            $cita = anticipadaCitaDe($profesional);
            AtencionFactory::new()->create(['cita_id' => $cita->id]);

            return $cita;
        }],
    ]);

    it('responde 404 aunque sea antes de tiempo', function (string $metodo, Closure $crearCita): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $cita = $crearCita($profesional);

        $respuesta = $metodo === 'get'
            ? $this->actingAs($profesional->user)->get(route('portal.atenciones.create', $cita))
            : $this->actingAs($profesional->user)->post(route('portal.atenciones.store', $cita), anticipadaDatosAtencion());

        $respuesta->assertNotFound();
    })->with([
        'formulario' => ['get'],
        'registro' => ['post'],
    ])->with('citas no atendibles');
});

describe('Cita::atendibleDesde y Cita::puedeAtenderse', function (): void {
    it('calcula el momento atendible restando 15 minutos al inicio', function (): void {
        $cita = new Cita(['inicio' => '2026-12-01 10:00:00']);

        expect(Cita::MINUTOS_ANTICIPACION_ATENCION)->toBe(15)
            ->and($cita->atendibleDesde()->format('Y-m-d H:i:s'))->toBe('2026-12-01 09:45:00');
    });

    it('indica si puede atenderse en el momento dado', function (string $momento, bool $esperado): void {
        $cita = new Cita(['inicio' => '2026-12-01 10:00:00']);

        expect($cita->puedeAtenderse(CarbonImmutable::parse($momento)))->toBe($esperado);
    })->with([
        'un segundo antes del límite' => ['2026-12-01 09:44:59', false],
        'exactamente en el límite' => ['2026-12-01 09:45:00', true],
        'después del inicio' => ['2026-12-01 10:30:00', true],
    ]);

    it('usa la hora actual cuando no se indica el momento', function (string $ahora, bool $esperado): void {
        $this->travelTo(CarbonImmutable::parse($ahora));
        $cita = new Cita(['inicio' => '2026-12-01 10:00:00']);

        expect($cita->puedeAtenderse())->toBe($esperado);
    })->with([
        'antes del límite' => ['2026-12-01 09:44:59', false],
        'en el límite' => ['2026-12-01 09:45:00', true],
    ]);
});
