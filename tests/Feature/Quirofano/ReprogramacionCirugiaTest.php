<?php

/**
 * Reprogramación de cirugías programadas (`portal.cirugias.reprogramar`,
 * `portal.cirugias.reprogramar.update`, `HospitalizacionService::rescheduleSurgery()`).
 *
 * Revalida profesionales distintos y activos, jornada y bloqueos, la
 * separación con otras cirugías (excluyendo la propia) y con citas, exige
 * reconfirmar el consentimiento y registra `cirugia_reprogramada` con los
 * valores anteriores y nuevos. El acceso por veterinario se cubre en
 * `Autorizacion/PropiedadClinicaTest` y por rol en `MatrizRolesTest`.
 */

use App\Models\Auditoria;
use App\Models\Cirugia;
use App\Models\User;
use App\Services\HospitalizacionService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea una cirugía programada el 3 de diciembre a las 10:00 (60 minutos)
 * con el consentimiento verificado dos días antes.
 *
 * @param  array<string, mixed>  $atributos
 */
function reprogramacionQxCirugia(array $atributos = [], ?CirugiaFactory $factory = null): Cirugia
{
    return ($factory ?? CirugiaFactory::new())->create([
        'programada_at' => CarbonImmutable::parse('2026-12-03 10:00'),
        'consentimiento_firmado_at' => now()->subDays(2),
        ...$atributos,
    ]);
}

/**
 * Datos válidos de reprogramación: mismo quirófano y profesionales, el 4 de
 * diciembre a las 15:00 durante 90 minutos, con el consentimiento reconfirmado.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function reprogramacionQxDatos(Cirugia $cirugia, array $cambios = []): array
{
    return [
        'espacio_id' => $cirugia->espacio_id,
        'cirujano_id' => $cirugia->cirujano_id,
        'anestesiologo_id' => $cirugia->anestesiologo_id,
        'programada_at' => '2026-12-04T15:00',
        'duracion_minutos' => 90,
        'consentimiento_firmado' => '1',
        ...$cambios,
    ];
}

/**
 * Usuario del veterinario responsable de la atención de la cirugía.
 */
function reprogramacionQxResponsable(Cirugia $cirugia): User
{
    return $cirugia->atencion->profesional->user;
}

/**
 * Campos de programación que una reprogramación rechazada no debe alterar.
 *
 * @return array<string, mixed>
 */
function reprogramacionQxHuella(Cirugia $cirugia): array
{
    return $cirugia->fresh()->only([
        'espacio_id',
        'cirujano_id',
        'anestesiologo_id',
        'programada_at',
        'duracion_minutos',
        'estado',
        'consentimiento_firmado_at',
        'consentimiento_verificado_por',
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 09:00:00'));
});

it('reprograma quirófano, profesionales y horario, reconfirma el consentimiento y lo audita', function (): void {
    $cirugia = reprogramacionQxCirugia();
    $anterior = reprogramacionQxHuella($cirugia);
    $quirofano = EspacioClinicoFactory::new()->quirofano()->create();
    $anestesiologo = ProfesionalFactory::new()->veterinario()->create();
    $administrador = UserFactory::new()->administrador()->create();

    $this->actingAs($administrador)
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia, [
            'espacio_id' => $quirofano->id,
            'anestesiologo_id' => $anestesiologo->id,
        ]))
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success', 'Cirugía '.$cirugia->folio.' reprogramada; se reservaron los nuevos horarios.');

    $cirugia->refresh();
    $auditoria = Auditoria::query()->where('accion', 'cirugia_reprogramada')->sole();

    expect($cirugia->only(['espacio_id', 'anestesiologo_id', 'duracion_minutos', 'estado', 'consentimiento_verificado_por']))->toBe([
        'espacio_id' => $quirofano->id,
        'anestesiologo_id' => $anestesiologo->id,
        'duracion_minutos' => 90,
        'estado' => 'programada',
        'consentimiento_verificado_por' => $administrador->id,
    ])
        ->and($cirugia->programada_at->toDateTimeString())->toBe('2026-12-04 15:00:00')
        ->and($cirugia->consentimiento_firmado_at->equalTo(now()))->toBeTrue()
        ->and($auditoria->entidad)->toBe('cirugia')
        ->and($auditoria->entidad_id)->toBe($cirugia->id)
        ->and($auditoria->user_id)->toBe($administrador->id)
        ->and($auditoria->datos_anteriores)->toBe([
            'espacio_id' => $anterior['espacio_id'],
            'cirujano_id' => $anterior['cirujano_id'],
            'anestesiologo_id' => $anterior['anestesiologo_id'],
            'programada_at' => '2026-12-03 10:00:00',
            'duracion_minutos' => 60,
            'consentimiento_firmado_at' => '2026-11-29 09:00:00',
            'consentimiento_verificado_por' => $anterior['consentimiento_verificado_por'],
        ])
        ->and($auditoria->datos_nuevos)->toBe([
            'espacio_id' => $quirofano->id,
            'cirujano_id' => $anterior['cirujano_id'],
            'anestesiologo_id' => $anestesiologo->id,
            'programada_at' => '2026-12-04 15:00:00',
            'duracion_minutos' => 90,
            'consentimiento_firmado_at' => '2026-12-01 09:00:00',
            'consentimiento_verificado_por' => $administrador->id,
        ]);
});

it('no considera ocupado el horario actual de la propia cirugía', function (): void {
    $cirugia = reprogramacionQxCirugia();

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia, [
            'programada_at' => '2026-12-03T10:30',
        ]))
        ->assertSessionHasNoErrors();

    expect($cirugia->fresh()->programada_at->toDateTimeString())->toBe('2026-12-03 10:30:00');
});

it('exige reconfirmar el consentimiento', function (): void {
    $cirugia = reprogramacionQxCirugia();
    $anterior = reprogramacionQxHuella($cirugia);
    $sinConsentimiento = array_diff_key(reprogramacionQxDatos($cirugia), ['consentimiento_firmado' => true]);
    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->from(route('portal.cirugias.reprogramar', $cirugia));

    $this->post(route('portal.cirugias.reprogramar.update', $cirugia), [...$sinConsentimiento, 'consentimiento_firmado' => '0'])
        ->assertRedirect(route('portal.cirugias.reprogramar', $cirugia))
        ->assertSessionHasErrors(['consentimiento_firmado' => 'Confirma que el propietario firmó el consentimiento antes de reprogramar la cirugía.']);
    $this->post(route('portal.cirugias.reprogramar.update', $cirugia), $sinConsentimiento)
        ->assertSessionHasErrors('consentimiento_firmado');

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
    $this->assertDatabaseCount('auditoria', 0);
});

it('rechaza reprogramar con datos de profesionales u horario inválidos', function (Closure $cambios, string $campo): void {
    $cirugia = reprogramacionQxCirugia();
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->from(route('portal.cirugias.reprogramar', $cirugia))
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia, $cambios($cirugia)))
        ->assertRedirect(route('portal.cirugias.reprogramar', $cirugia))
        ->assertSessionHasErrors($campo);

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
})->with([
    'mismo profesional en ambos roles' => [fn (Cirugia $cirugia): array => ['anestesiologo_id' => $cirugia->cirujano_id], 'anestesiologo_id'],
    'cirujano inactivo' => [fn (Cirugia $cirugia): array => ['cirujano_id' => ProfesionalFactory::new()->inactivo()->create()->id], 'cirujano_id'],
    'fecha pasada' => [fn (Cirugia $cirugia): array => ['programada_at' => '2026-12-01T08:00'], 'programada_at'],
    'duración fuera de rango' => [fn (Cirugia $cirugia): array => ['duracion_minutos' => 721], 'duracion_minutos'],
]);

it('rechaza un horario fuera de la jornada del cirujano', function (): void {
    $cirujano = ProfesionalFactory::new()->veterinario()->conHorario(inicio: '08:00', fin: '20:00')->create();
    $cirugia = reprogramacionQxCirugia(['cirujano_id' => $cirujano->id]);
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia, [
            'programada_at' => '2026-12-04T19:30',
        ]))
        ->assertSessionHasErrors('programada_at');

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
});

it('rechaza un horario con un bloqueo de agenda del anestesiólogo', function (): void {
    $anestesiologo = ProfesionalFactory::new()->veterinario()
        ->conBloqueo(CarbonImmutable::parse('2026-12-04 16:00'), CarbonImmutable::parse('2026-12-04 17:00'))
        ->create();
    $cirugia = reprogramacionQxCirugia(['anestesiologo_id' => $anestesiologo->id]);
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia))
        ->assertSessionHasErrors('programada_at');

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
});

it('rechaza un horario a menos de 90 minutos de otra cirugía del quirófano', function (): void {
    $cirugia = reprogramacionQxCirugia();
    reprogramacionQxCirugia([
        'espacio_id' => $cirugia->espacio_id,
        'programada_at' => CarbonImmutable::parse('2026-12-04 17:30'),
    ]);
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia))
        ->assertSessionHasErrors(['programada_at' => 'El quirófano, el cirujano o el anestesiólogo ya tienen un procedimiento en ese horario.']);

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
});

it('rechaza un horario que se cruza con una cita del anestesiólogo', function (): void {
    $cirugia = reprogramacionQxCirugia();
    CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse('2026-12-04 17:00'))
        ->create(['profesional_id' => $cirugia->anestesiologo_id]);
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia))
        ->assertSessionHasErrors(['programada_at' => 'El cirujano o el anestesiólogo tienen una cita que se cruza con el horario de cirugía.']);

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
});

it('rechaza reprogramar una cirugía de una atención cerrada', function (): void {
    $cirugia = reprogramacionQxCirugia([
        'atencion_id' => AtencionFactory::new()->conNotaClinica()->cerrada()->create()->id,
    ]);
    $anterior = reprogramacionQxHuella($cirugia);

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia))
        ->assertSessionHasErrors(['cirugia' => 'La atención está cerrada y no admite cambios en sus procedimientos.']);

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
});

it('rechaza reprogramar una cirugía que no está programada', function (string $estado): void {
    $cirugia = reprogramacionQxCirugia(factory: CirugiaFactory::new()->{$estado}());
    $anterior = reprogramacionQxHuella($cirugia);
    $this->actingAs(reprogramacionQxResponsable($cirugia));

    $this->post(route('portal.cirugias.reprogramar.update', $cirugia), reprogramacionQxDatos($cirugia))
        ->assertSessionHasErrors(['cirugia' => 'Solo se pueden reprogramar cirugías programadas.']);
    $this->get(route('portal.cirugias.reprogramar', $cirugia))
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasErrors(['cirugia' => 'Solo se pueden reprogramar cirugías programadas.']);

    expect(reprogramacionQxHuella($cirugia))->toEqual($anterior);
    $this->assertDatabaseCount('auditoria', 0);
})->with(['completada', 'cancelada']);

it('rechaza reprogramar con una instancia obsoleta completada entretanto', function (): void {
    $cirugiaObsoleta = reprogramacionQxCirugia();
    Cirugia::query()->whereKey($cirugiaObsoleta->id)->update(['estado' => 'completada']);

    expect(fn () => app(HospitalizacionService::class)->rescheduleSurgery(
        $cirugiaObsoleta,
        reprogramacionQxDatos($cirugiaObsoleta),
        reprogramacionQxResponsable($cirugiaObsoleta),
    ))->toThrow(ValidationException::class, 'Solo se pueden reprogramar cirugías programadas.');

    expect($cirugiaObsoleta->fresh()->programada_at->toDateTimeString())->toBe('2026-12-03 10:00:00');
    $this->assertDatabaseCount('auditoria', 0);
});

it('rechaza con 404 reprogramar con una instancia obsoleta si el profesional ya no participa', function (): void {
    $cirugiaObsoleta = reprogramacionQxCirugia();
    $anestesiologoAnterior = $cirugiaObsoleta->anestesiologo->user;
    $nuevoAnestesiologo = ProfesionalFactory::new()->veterinario()->create();
    Cirugia::query()->whereKey($cirugiaObsoleta->id)->update(['anestesiologo_id' => $nuevoAnestesiologo->id]);

    expect(fn () => app(HospitalizacionService::class)->rescheduleSurgery(
        $cirugiaObsoleta,
        reprogramacionQxDatos($cirugiaObsoleta, ['anestesiologo_id' => $nuevoAnestesiologo->id]),
        $anestesiologoAnterior,
    ))->toThrow(ModelNotFoundException::class);

    expect($cirugiaObsoleta->fresh()->programada_at->toDateTimeString())->toBe('2026-12-03 10:00:00');
    $this->assertDatabaseCount('auditoria', 0);
});

it('muestra el formulario de reprogramación con los datos actuales', function (): void {
    $cirugia = reprogramacionQxCirugia();

    $this->actingAs(reprogramacionQxResponsable($cirugia))
        ->get(route('portal.cirugias.reprogramar', $cirugia))
        ->assertOk()
        ->assertSee($cirugia->folio)
        ->assertSee('03/12/2026 10:00')
        ->assertSee('action="'.route('portal.cirugias.reprogramar.update', $cirugia).'"', false)
        ->assertSee('name="consentimiento_firmado"', false);
});
