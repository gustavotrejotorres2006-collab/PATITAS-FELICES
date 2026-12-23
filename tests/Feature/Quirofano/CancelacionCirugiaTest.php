<?php

/**
 * Cancelación de cirugías programadas (`portal.cirugias.cancelar`,
 * `HospitalizacionService::cancelSurgery()`).
 *
 * El motivo es obligatorio y queda en la cirugía y en la auditoría
 * (`cirugia_cancelada`, que solo indica `motivo_registrado`). La cancelación libera el quirófano y la agenda de
 * ambos profesionales, se permite aunque la hora ya haya pasado y no toca el
 * estado del quirófano ni la atención. El acceso por veterinario (404/403) se
 * cubre en `Autorizacion/PropiedadClinicaTest` y por rol en `MatrizRolesTest`.
 */

use App\Models\Auditoria;
use App\Models\Cirugia;
use App\Models\User;
use App\Services\CitaService;
use App\Services\HospitalizacionService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea una cirugía programada el 3 de diciembre a las 10:00 (60 minutos).
 *
 * @param  array<string, mixed>  $atributos
 */
function cancelacionCirugia(array $atributos = [], ?CirugiaFactory $factory = null): Cirugia
{
    return ($factory ?? CirugiaFactory::new())->create([
        'programada_at' => CarbonImmutable::parse('2026-12-03 10:00'),
        ...$atributos,
    ]);
}

/**
 * Usuario del veterinario responsable de la atención de la cirugía.
 */
function cancelacionResponsable(Cirugia $cirugia): User
{
    return $cirugia->atencion->profesional->user;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

it('cancela la cirugía con su motivo, guarda quién y cuándo y lo audita', function (): void {
    $cirugia = cancelacionCirugia();
    $usuario = cancelacionResponsable($cirugia);

    $this->actingAs($usuario)
        ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => '  El propietario pospuso el procedimiento.  '])
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Cirugía '.$cirugia->folio.' cancelada; sus horarios quedaron disponibles.');

    $cirugia->refresh();
    $auditoria = Auditoria::query()->where('accion', 'cirugia_cancelada')->sole();

    expect($cirugia->estado)->toBe('cancelada')
        ->and($cirugia->cancelada_at->equalTo(now()))->toBeTrue()
        ->and($cirugia->cancelada_por)->toBe($usuario->id)
        ->and($cirugia->motivo_cancelacion)->toBe('El propietario pospuso el procedimiento.')
        ->and($cirugia->canceladaPor->is($usuario))->toBeTrue()
        ->and($cirugia->espacio->fresh()->estado)->toBe('disponible')
        ->and($cirugia->atencion->fresh()->estado)->toBe('abierta')
        ->and($auditoria->entidad)->toBe('cirugia')
        ->and($auditoria->entidad_id)->toBe($cirugia->id)
        ->and($auditoria->user_id)->toBe($usuario->id)
        ->and($auditoria->datos_anteriores)->toBe(['estado' => 'programada', 'programada_at' => '2026-12-03 10:00:00'])
        ->and($auditoria->datos_nuevos)->toBe(['estado' => 'cancelada', 'motivo_registrado' => true]);
});

it('permite al Administrador cancelar cualquier cirugía', function (): void {
    $cirugia = cancelacionCirugia();
    $administrador = UserFactory::new()->administrador()->create();

    $this->actingAs($administrador)
        ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => 'Quirófano reasignado.'])
        ->assertSessionHasNoErrors();

    expect($cirugia->fresh()->estado)->toBe('cancelada')
        ->and($cirugia->fresh()->cancelada_por)->toBe($administrador->id);
});

it('exige un motivo válido para cancelar', function (mixed $motivo): void {
    $cirugia = cancelacionCirugia();

    $this->actingAs(cancelacionResponsable($cirugia))
        ->from(route('portal.hospitalizaciones.index'))
        ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => $motivo])
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasErrorsIn('cancelarCirugia', 'motivo_cancelacion');

    expect($cirugia->fresh()->estado)->toBe('programada')
        ->and($cirugia->fresh()->motivo_cancelacion)->toBeNull();
    $this->assertDatabaseCount('auditoria', 0);
})->with([
    'vacío' => [''],
    'solo espacios' => ['   '],
    'más de 1000 caracteres' => [str_repeat('a', 1001)],
]);

it('permite cancelar una cirugía cuya hora ya pasó', function (): void {
    $cirugia = cancelacionCirugia(['programada_at' => CarbonImmutable::parse('2026-11-30 10:00')]);

    $this->actingAs(cancelacionResponsable($cirugia))
        ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => 'No se realizó.'])
        ->assertSessionHasNoErrors();

    expect($cirugia->fresh()->estado)->toBe('cancelada');
});

it('rechaza cancelar una cirugía que no está programada', function (string $estado): void {
    $cirugia = cancelacionCirugia(factory: CirugiaFactory::new()->{$estado}());
    $antes = $cirugia->fresh()->only(['estado', 'cancelada_at', 'cancelada_por', 'motivo_cancelacion']);

    $this->actingAs(cancelacionResponsable($cirugia))
        ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => 'Intento repetido.'])
        ->assertSessionHasErrors(['cirugia' => 'Solo se pueden cancelar cirugías programadas.']);

    expect($cirugia->fresh()->only(['estado', 'cancelada_at', 'cancelada_por', 'motivo_cancelacion']))->toEqual($antes);
    $this->assertDatabaseCount('auditoria', 0);
})->with(['completada', 'cancelada']);

it('rechaza cancelar con una instancia obsoleta ya completada', function (): void {
    $cirugiaObsoleta = cancelacionCirugia();
    Cirugia::query()->whereKey($cirugiaObsoleta->id)->update(['estado' => 'completada']);

    expect(fn () => app(HospitalizacionService::class)->cancelSurgery(
        $cirugiaObsoleta,
        'Motivo',
        cancelacionResponsable($cirugiaObsoleta),
    ))->toThrow(ValidationException::class, 'Solo se pueden cancelar cirugías programadas.');

    expect($cirugiaObsoleta->fresh()->estado)->toBe('completada');
});

it('rechaza con 404 cancelar con una instancia obsoleta si el profesional ya no participa', function (): void {
    $cirugiaObsoleta = cancelacionCirugia();
    $anestesiologoAnterior = $cirugiaObsoleta->anestesiologo->user;
    Cirugia::query()->whereKey($cirugiaObsoleta->id)
        ->update(['anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id]);

    expect(fn () => app(HospitalizacionService::class)->cancelSurgery(
        $cirugiaObsoleta,
        'Motivo',
        $anestesiologoAnterior,
    ))->toThrow(ModelNotFoundException::class);

    expect($cirugiaObsoleta->fresh()->estado)->toBe('programada');
    $this->assertDatabaseCount('auditoria', 0);
});

it('libera el quirófano y a ambos profesionales para otra cirugía en la misma franja', function (): void {
    $cirugia = cancelacionCirugia();
    $otraAtencion = AtencionFactory::new()->conNotaClinica()->create();
    $datos = [
        'atencion_id' => $otraAtencion->id,
        'espacio_id' => $cirugia->espacio_id,
        'cirujano_id' => $cirugia->cirujano_id,
        'anestesiologo_id' => $cirugia->anestesiologo_id,
        'programada_at' => '2026-12-03T10:00',
        'duracion_minutos' => 60,
    ];
    $servicio = app(HospitalizacionService::class);

    expect(fn () => $servicio->scheduleSurgery($datos, cancelacionResponsable($cirugia)))
        ->toThrow(ValidationException::class, 'El quirófano, el cirujano o el anestesiólogo ya tienen un procedimiento en ese horario.');

    $servicio->cancelSurgery($cirugia, 'Se reprograma con otro paciente.', cancelacionResponsable($cirugia));

    expect($servicio->scheduleSurgery($datos, cancelacionResponsable($cirugia))->estado)->toBe('programada');
});

it('libera la agenda del cirujano para una cita en la misma franja', function (): void {
    $cirugia = cancelacionCirugia();
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $agendar = fn () => app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        $cirugia->cirujano,
        new Collection([ServicioFactory::new()->create()]),
        CarbonImmutable::parse('2026-12-03 10:00'),
        false,
        null,
        $cirugia->cirujano->user_id,
    );

    expect($agendar)->toThrow(ValidationException::class, 'El profesional tiene una cirugía programada en ese horario.');

    app(HospitalizacionService::class)->cancelSurgery($cirugia, 'Cancelada por el propietario.', cancelacionResponsable($cirugia));

    expect($agendar()->estado)->toBe('pendiente');
});

it('permite cerrar la atención después de cancelar su cirugía', function (): void {
    $cirugia = cancelacionCirugia();
    $usuario = cancelacionResponsable($cirugia);
    $this->actingAs($usuario);

    $this->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => 'Tratamiento médico en lugar de cirugía.'])
        ->assertSessionHasNoErrors();
    $this->post(route('portal.atenciones.cerrar', $cirugia->atencion))
        ->assertSessionHasNoErrors();

    expect($cirugia->atencion->fresh()->estado)->toBe('cerrada');
});

it('ofrece en el tablero cancelar y reprogramar solo las cirugías programadas', function (): void {
    $programada = cancelacionCirugia();
    $cancelada = cancelacionCirugia(factory: CirugiaFactory::new()->cancelada());

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertOk()
        ->assertSee('action="'.route('portal.cirugias.cancelar', $programada).'"', false)
        ->assertSee('href="'.route('portal.cirugias.reprogramar', $programada).'"', false)
        ->assertSee('data-confirmacion="¿Cancelar la cirugía '.$programada->folio, false)
        ->assertDontSee(route('portal.cirugias.cancelar', $cancelada))
        ->assertDontSee($cancelada->folio);
});
