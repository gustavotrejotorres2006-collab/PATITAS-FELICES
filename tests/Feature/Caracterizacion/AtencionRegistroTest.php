<?php

/**
 * Caracterización del registro clínico: `ClinicaService::recordAppointment()`,
 * el versionado de notas con `appendNote()` y las notas generadas por el
 * monitoreo hospitalario (`HospitalizacionService::recordMonitoring()`).
 */

use App\Models\Atencion;
use App\Models\Cita;
use App\Models\NotaClinica;
use App\Services\ClinicaService;
use App\Services\HospitalizacionService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Registra la atención de la cita con su propio profesional y usuario.
 *
 * @param  array<string, mixed>  $datos
 */
function registroAtender(Cita $cita, array $datos = []): Atencion
{
    $profesional = $cita->profesional;

    return app(ClinicaService::class)->recordAppointment(
        $cita,
        $profesional,
        $profesional->user,
        array_merge([
            'fecha_atencion' => '2026-12-01T09:30',
            'motivo' => null,
            'diagnostico' => 'Dermatitis alérgica',
            'nota' => 'Prurito generalizado; se indica antihistamínico.',
        ], $datos),
        new Collection,
        app(InventarioService::class),
    );
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
});

it('registra la atención completa y marca la cita como completada', function (): void {
    $cita = CitaFactory::new()->enCurso()->confirmada()->create(['motivo' => 'Revisión anual']);

    $atencion = registroAtender($cita, ['fecha_atencion' => '2026-12-01T09:30']);

    expect($atencion->folio)->toMatch('/^ATN-[0-9A-Z]{26}$/')
        ->and($atencion->cita_id)->toBe($cita->id)
        ->and($atencion->mascota_id)->toBe($cita->mascota_id)
        ->and($atencion->propietario_id)->toBe($cita->propietario_id)
        ->and($atencion->profesional_id)->toBe($cita->profesional_id)
        ->and($atencion->creado_por)->toBe($cita->profesional->user_id)
        ->and($atencion->estado)->toBe('abierta')
        ->and($atencion->hospitalizacion_recomendada)->toBeFalse()
        ->and($atencion->fecha_atencion->format('Y-m-d H:i'))->toBe('2026-12-01 09:30')
        ->and($cita->fresh()->estado)->toBe('completada');

    $this->assertDatabaseHas('atencion_diagnosticos', [
        'atencion_id' => $atencion->id,
        'diagnostico_personalizado' => 'Dermatitis alérgica',
    ]);
    $this->assertDatabaseHas('notas_clinicas', [
        'atencion_id' => $atencion->id,
        'profesional_id' => $cita->profesional_id,
        'autor_id' => $cita->profesional->user_id,
        'contenido' => 'Prurito generalizado; se indica antihistamínico.',
        'version' => 1,
        'nota_anterior_id' => null,
    ]);
});

it('hereda el motivo de la cita cuando viene vacío', function (): void {
    $cita = CitaFactory::new()->enCurso()->create(['motivo' => 'Vómito recurrente']);

    $atencion = registroAtender($cita, ['fecha_atencion' => '2026-12-01T09:30', 'motivo' => null]);

    expect($atencion->motivo)->toBe('Vómito recurrente');
});

it('conserva el motivo propio de la atención cuando se indica', function (): void {
    $cita = CitaFactory::new()->enCurso()->create(['motivo' => 'Vómito recurrente']);

    $atencion = registroAtender($cita, ['fecha_atencion' => '2026-12-01T09:30', 'motivo' => 'Diarrea aguda']);

    expect($atencion->motivo)->toBe('Diarrea aguda');
});

it('no registra signos vitales si no se captura ningún dato', function (): void {
    $atencion = registroAtender(CitaFactory::new()->enCurso()->create(), [
        'fecha_atencion' => '2026-12-01T09:30',
        'peso_kg' => null,
        'temperatura_c' => null,
    ]);

    expect($atencion->signosVitales()->count())->toBe(0);
});

it('registra los signos vitales capturados con sus observaciones', function (): void {
    $atencion = registroAtender(CitaFactory::new()->enCurso()->create(), [
        'fecha_atencion' => '2026-12-01T09:30',
        'peso_kg' => '12.5',
        'temperatura_c' => null,
        'observaciones_vitales' => 'Mucosas rosadas',
    ]);

    $this->assertDatabaseCount('signos_vitales', 1);
    $this->assertDatabaseHas('signos_vitales', [
        'atencion_id' => $atencion->id,
        'peso_kg' => 12.5,
        'temperatura_c' => null,
        'observaciones' => 'Mucosas rosadas',
    ]);
});

it('registra la recomendación de hospitalización', function (): void {
    $atencion = registroAtender(CitaFactory::new()->enCurso()->create(), [
        'fecha_atencion' => '2026-12-01T09:30',
        'hospitalizacion_recomendada' => '1',
    ]);

    expect($atencion->fresh()->hospitalizacion_recomendada)->toBeTrue();
});

it('encadena las versiones de nota v1, v2 y v3', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica('Versión inicial')->create();
    $profesional = $atencion->profesional;
    $servicio = app(ClinicaService::class);

    $segunda = $servicio->appendNote($atencion, $profesional, $profesional->user, ['contenido' => 'Segunda evolución']);
    $tercera = $servicio->appendNote($atencion, $profesional, $profesional->user, ['contenido' => 'Tercera evolución']);
    $primera = NotaClinica::query()->where('atencion_id', $atencion->id)->where('version', 1)->firstOrFail();

    expect($segunda->version)->toBe(2)
        ->and($segunda->nota_anterior_id)->toBe($primera->id)
        ->and($tercera->version)->toBe(3)
        ->and($tercera->nota_anterior_id)->toBe($segunda->id)
        ->and($tercera->autor_id)->toBe($profesional->user_id)
        ->and($atencion->notas()->count())->toBe(3)
        ->and($primera->fresh()->contenido)->toBe('Versión inicial');
});

it('versiona la nota clínica al registrar un monitoreo hospitalario', function (): void {
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $usuario = $atencion->profesional->user;
    $servicio = app(HospitalizacionService::class);
    $hospitalizacion = $servicio->admit($atencion, EspacioClinicoFactory::new()->hospitalizacion()->create(), $usuario);
    $notaInicial = $atencion->notas()->firstOrFail();

    $this->travel(4)->hours();
    $servicio->recordMonitoring($hospitalizacion, [
        'temperatura_c' => 38.9,
        'tratamiento' => 'Fluidoterapia',
        'nota_progreso' => 'Mejora del apetito.',
    ], $usuario);

    $this->assertDatabaseHas('notas_clinicas', [
        'atencion_id' => $atencion->id,
        'profesional_id' => $atencion->profesional_id,
        'autor_id' => $usuario->id,
        'contenido' => 'Mejora del apetito.',
        'version' => 2,
        'nota_anterior_id' => $notaInicial->id,
    ]);
    expect($hospitalizacion->monitoreos()->count())->toBe(1);
});

it('rechaza un monitoreo antes de cuatro horas desde el ingreso', function (): void {
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $usuario = $atencion->profesional->user;
    $servicio = app(HospitalizacionService::class);
    $hospitalizacion = $servicio->admit($atencion, EspacioClinicoFactory::new()->hospitalizacion()->create(), $usuario);

    $this->travel(239)->minutes();

    expect(fn () => $servicio->recordMonitoring($hospitalizacion, [
        'temperatura_c' => 38.9,
        'tratamiento' => 'Fluidoterapia',
        'nota_progreso' => 'Temprano',
    ], $usuario))->toThrow(ValidationException::class, 'El siguiente monitoreo estará disponible a partir de');

    expect($atencion->notas()->count())->toBe(1);
});
