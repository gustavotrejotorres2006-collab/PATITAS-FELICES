<?php

/**
 * Caracterización del ciclo de vida de los espacios clínicos en
 * `App\Services\HospitalizacionService`:
 *
 * disponible → ocupado (ingreso) → limpieza (alta o cirugía completada) → disponible (desinfección).
 *
 * Incluye los rechazos de desinfección, de cierre de cirugía con el quirófano
 * pendiente de limpieza o antes de su hora, y del consentimiento de un propietario
 * distinto al de la atención.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\EspacioClinico;
use App\Models\User;
use App\Services\HospitalizacionService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Programa una cirugía para pasado mañana a las 10:00 (mañana a esa hora está la cita de la atención) en el quirófano indicado.
 *
 * @param  array<string, mixed>  $datos
 */
function quirofanoProgramar(Atencion $atencion, EspacioClinico $quirofano, array $datos = []): Cirugia
{
    return app(HospitalizacionService::class)->scheduleSurgery(array_merge([
        'atencion_id' => $atencion->id,
        'espacio_id' => $quirofano->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => '2026-12-03T10:00',
        'duracion_minutos' => 60,
    ], $datos), $atencion->profesional->user);
}

/**
 * Usuario del profesional que atiende la atención.
 */
function quirofanoUsuario(Atencion $atencion): User
{
    return $atencion->profesional->user;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

it('recorre el ciclo de la cama: disponible, ocupada, en limpieza y disponible', function (): void {
    $servicio = app(HospitalizacionService::class);
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $usuario = quirofanoUsuario($atencion);
    $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

    $hospitalizacion = $servicio->admit($atencion, $cama, $usuario);
    expect($cama->fresh()->estado)->toBe('ocupado')
        ->and($hospitalizacion->folio)->toMatch('/^HOS-[0-9A-Z]{26}$/')
        ->and($hospitalizacion->estado)->toBe('internada');

    $this->travel(4)->hours();
    $servicio->recordMonitoring($hospitalizacion, [
        'temperatura_c' => 38.4,
        'tratamiento' => 'Analgesia',
        'nota_progreso' => 'Sin dolor a la palpación.',
    ], $usuario);
    $servicio->discharge($hospitalizacion, $usuario);
    expect($cama->fresh()->estado)->toBe('limpieza')
        ->and($hospitalizacion->fresh()->estado)->toBe('alta')
        ->and($hospitalizacion->fresh()->dada_por)->toBe($usuario->id);

    $servicio->disinfect($cama, $usuario);
    expect($cama->fresh()->estado)->toBe('disponible')
        ->and($cama->fresh()->desinfectado_por)->toBe($usuario->id)
        ->and($cama->fresh()->desinfectado_at->toDateTimeString())->toBe('2026-12-01 13:00:00');
});

it('rechaza el alta sin una nota de progreso registrada', function (): void {
    $servicio = app(HospitalizacionService::class);
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();
    $hospitalizacion = $servicio->admit($atencion, $cama, quirofanoUsuario($atencion));

    expect(fn () => $servicio->discharge($hospitalizacion, quirofanoUsuario($atencion)))
        ->toThrow(ValidationException::class, 'Registra al menos una nota de progreso antes de dar el alta.');

    expect($cama->fresh()->estado)->toBe('ocupado');
});

it('rechaza internar una atención sin recomendación de hospitalización', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

    expect(fn () => app(HospitalizacionService::class)->admit($atencion, $cama, quirofanoUsuario($atencion)))
        ->toThrow(ValidationException::class, 'La atención debe recomendar hospitalización antes del ingreso.');

    expect($cama->fresh()->estado)->toBe('disponible');
    $this->assertDatabaseCount('hospitalizaciones', 0);
});

it('deja el quirófano en limpieza al completar una cirugía y disponible tras desinfectarlo', function (): void {
    $servicio = app(HospitalizacionService::class);
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $quirofano = EspacioClinicoFactory::new()->quirofano()->create();
    $cirugia = quirofanoProgramar($atencion, $quirofano);

    $this->travelTo(CarbonImmutable::parse('2026-12-03 11:00:00'));
    $completada = $servicio->completeSurgery($cirugia, [], quirofanoUsuario($atencion));

    expect($completada->estado)->toBe('completada')
        ->and($completada->completada_por)->toBe(quirofanoUsuario($atencion)->id)
        ->and($quirofano->fresh()->estado)->toBe('limpieza');

    $servicio->disinfect($quirofano, quirofanoUsuario($atencion));

    expect($quirofano->fresh()->estado)->toBe('disponible');
});

it('rechaza desinfectar un espacio que no está en limpieza', function (string $estado): void {
    $espacio = EspacioClinicoFactory::new()->create(['estado' => $estado]);
    $atencion = AtencionFactory::new()->create();

    expect(fn () => app(HospitalizacionService::class)->disinfect($espacio, quirofanoUsuario($atencion)))
        ->toThrow(ValidationException::class, 'Solo se puede desinfectar un espacio que esté pendiente de limpieza.');

    expect($espacio->fresh()->estado)->toBe($estado)
        ->and($espacio->fresh()->desinfectado_at)->toBeNull();
})->with(['disponible', 'ocupado']);

it('rechaza completar una cirugía con el quirófano pendiente de limpieza', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $quirofano = EspacioClinicoFactory::new()->quirofano()->create();
    $cirugia = quirofanoProgramar($atencion, $quirofano);
    $quirofano->update(['estado' => 'limpieza']);

    $this->travelTo(CarbonImmutable::parse('2026-12-03 11:00:00'));

    expect(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, [], quirofanoUsuario($atencion)))
        ->toThrow(ValidationException::class, 'El quirófano debe estar disponible y desinfectado para cerrar la cirugía.');

    expect($cirugia->fresh()->estado)->toBe('programada');
});

it('rechaza completar una cirugía antes de su hora programada', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $cirugia = quirofanoProgramar($atencion, EspacioClinicoFactory::new()->quirofano()->create());

    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:59:59'));

    expect(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, [], quirofanoUsuario($atencion)))
        ->toThrow(ValidationException::class, 'La cirugía no puede marcarse como terminada antes de la hora programada.');

    expect($cirugia->fresh()->estado)->toBe('programada');
});

it('permite completar la cirugía exactamente a su hora programada', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $cirugia = quirofanoProgramar($atencion, EspacioClinicoFactory::new()->quirofano()->create());

    $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00'));

    expect(app(HospitalizacionService::class)->completeSurgery($cirugia, [], quirofanoUsuario($atencion))->estado)
        ->toBe('completada');
});

it('rechaza el consentimiento de un propietario distinto al de la atención', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $otroPropietario = PropietarioFactory::new()->create();

    try {
        quirofanoProgramar($atencion, EspacioClinicoFactory::new()->quirofano()->create(), [
            'propietario_id' => $otroPropietario->id,
        ]);
        $this->fail('Se esperaba una ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'propietario_id' => ['El consentimiento debe corresponder al propietario de la atención.'],
        ]);
    }

    $this->assertDatabaseCount('cirugias', 0);
});

it('registra la cirugía con el propietario de la atención y su consentimiento', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->create();

    $cirugia = quirofanoProgramar($atencion, EspacioClinicoFactory::new()->quirofano()->create(), [
        'propietario_id' => null,
    ]);

    expect($cirugia->folio)->toMatch('/^CIR-[0-9A-Z]{26}$/')
        ->and($cirugia->propietario_id)->toBe($atencion->propietario_id)
        ->and($cirugia->estado)->toBe('programada')
        ->and($cirugia->consentimiento_verificado_por)->toBe(quirofanoUsuario($atencion)->id)
        ->and($cirugia->consentimiento_firmado_at->toDateTimeString())->toBe('2026-12-01 09:00:00');
});
