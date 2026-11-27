<?php

/**
 * Consulta de horarios disponibles del formulario de nueva cita
 * (`GET portal.citas.horarios-disponibles`, `CitaService::horariosDisponibles()`).
 *
 * - Valida profesional y servicios activos, fecha de hoy en adelante y al
 *   menos un servicio; los errores se devuelven como 422 JSON.
 * - Sugiere inicios cada 30 minutos que pasarían las mismas comprobaciones que
 *   `CitaService::schedule()`: jornada, bloqueos (del profesional y de la
 *   clínica), separación con otras citas, duración total de los servicios y,
 *   con `mascota_id`, solapamiento con otras citas de la mascota.
 * - La respuesta no expone datos de otras citas, mascotas ni propietarios.
 */

use App\Models\Cirugia;
use App\Models\Profesional;
use App\Models\Servicio;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Fecha consultada por defecto: jueves 26 de noviembre de 2026 (día ISO 4).
 */
const HORARIOS_FECHA = '2026-11-26';

/**
 * URL de la consulta para el profesional y los servicios indicados.
 *
 * @param  list<Servicio>  $servicios
 * @param  array<string, mixed>  $cambios
 */
function horariosUrl(Profesional $profesional, array $servicios, array $cambios = []): string
{
    return route('portal.citas.horarios-disponibles', array_merge([
        'profesional_id' => $profesional->id,
        'fecha' => HORARIOS_FECHA,
        'servicios' => array_map(fn (Servicio $servicio): int => $servicio->id, $servicios),
    ], $cambios));
}

/**
 * Profesional activo con jornada el día consultado en el tramo indicado.
 */
function horariosProfesional(string $inicio, string $fin): Profesional
{
    return ProfesionalFactory::new()
        ->conHorario([CarbonImmutable::parse(HORARIOS_FECHA)->isoWeekday()], $inicio, $fin)
        ->create();
}

/**
 * Horarios devueltos por la consulta como recepcionista.
 *
 * @param  list<Servicio>  $servicios
 * @param  array<string, mixed>  $cambios
 * @return list<string>
 */
function horariosConsultados(Profesional $profesional, array $servicios, array $cambios = []): array
{
    return test()->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl($profesional, $servicios, $cambios))
        ->assertOk()
        ->json('data.horarios');
}

/**
 * Crea una cirugía de 60 minutos a las 10:00 del día consultado en la que
 * `$profesional` participa en el rol indicado (`cirujano_id` o
 * `anestesiologo_id`); el otro rol lo ocupa un profesional distinto.
 */
function horariosCirugia(Profesional $profesional, string $rol, string $estado = 'programada', string $hora = '10:00'): Cirugia
{
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $otroProfesional = ProfesionalFactory::new()->veterinario()->create();

    return Cirugia::query()->create([
        'folio' => 'CIR-HORARIOS-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $rol === 'cirujano_id' ? $profesional->id : $otroProfesional->id,
        'anestesiologo_id' => $rol === 'anestesiologo_id' ? $profesional->id : $otroProfesional->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => CarbonImmutable::parse(HORARIOS_FECHA.' '.$hora),
        'duracion_minutos' => 60,
        'estado' => $estado,
        'consentimiento_firmado_at' => now(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
});

it('devuelve todos los inicios del día cada 30 minutos con la duración de los servicios', function (string $rol): void {
    $profesional = ProfesionalFactory::new()->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();

    $esperados = [];
    for ($minuto = 0; $minuto < 24 * 60; $minuto += 30) {
        $esperados[] = sprintf('%02d:%02d', intdiv($minuto, 60), $minuto % 60);
    }

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->getJson(horariosUrl($profesional, [$servicio]))
        ->assertOk()
        ->assertExactJson([
            'data' => [
                'fecha' => HORARIOS_FECHA,
                'duracion_minutos' => 30,
                'intervalo_minutos' => 30,
                'horarios' => $esperados,
            ],
        ]);
})->with(['Recepcionista', 'Administrador']);

it('prohíbe la consulta al veterinario', function (): void {
    $this->actingAs(UserFactory::new()->veterinario()->create())
        ->getJson(horariosUrl(ProfesionalFactory::new()->create(), [ServicioFactory::new()->create()]))
        ->assertForbidden();
});

it('redirige al invitado al inicio de sesión', function (): void {
    $this->get(horariosUrl(ProfesionalFactory::new()->create(), [ServicioFactory::new()->create()]))
        ->assertRedirect('/login');
});

it('rechaza consultas no válidas con 422', function (Closure $cambios, string $campo): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl(ProfesionalFactory::new()->create(), [ServicioFactory::new()->create()], $cambios()))
        ->assertUnprocessable()
        ->assertJsonValidationErrors($campo);
})->with([
    'profesional inactivo' => [fn (): array => ['profesional_id' => ProfesionalFactory::new()->inactivo()->create()->id], 'profesional_id'],
    'servicio inactivo' => [fn (): array => ['servicios' => [ServicioFactory::new()->inactivo()->create()->id]], 'servicios.0'],
    'fecha pasada' => [fn (): array => ['fecha' => '2026-11-24'], 'fecha'],
    'fecha con formato incorrecto' => [fn (): array => ['fecha' => '26/11/2026'], 'fecha'],
    'sin servicios' => [fn (): array => ['servicios' => []], 'servicios'],
    'servicio quirúrgico' => [fn (): array => ['servicios' => [ServicioFactory::new()->cirugia()->create()->id]], 'servicios'],
]);

it('excluye los inicios que no respetan la separación con otra cita del profesional', function (): void {
    $profesional = horariosProfesional('09:00', '13:00');
    CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->conServicio()
        ->create(['profesional_id' => $profesional->id]);
    CitaFactory::new()
        ->cancelada()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 12:00'))
        ->create(['profesional_id' => $profesional->id]);

    expect(horariosConsultados($profesional, [ServicioFactory::new()->duracion(30)->create()]))
        ->toBe(['09:00', '11:00', '11:30', '12:00', '12:30']);
});

it('excluye los bloqueos del profesional y de la clínica y lo que queda fuera de la jornada', function (): void {
    $profesional = horariosProfesional('09:00', '12:00');
    BloqueoAgendaFactory::new()
        ->paraProfesional($profesional)
        ->entre(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'), CarbonImmutable::parse(HORARIOS_FECHA.' 11:00'))
        ->create();
    BloqueoAgendaFactory::new()
        ->global()
        ->entre(CarbonImmutable::parse(HORARIOS_FECHA.' 11:30'), CarbonImmutable::parse(HORARIOS_FECHA.' 12:00'))
        ->create();

    expect(horariosConsultados($profesional, [ServicioFactory::new()->duracion(30)->create()]))
        ->toBe(['09:00', '09:30', '11:00']);
});

it('suma la duración de los servicios y no ofrece inicios que excedan la jornada', function (): void {
    $profesional = horariosProfesional('09:00', '11:00');
    $servicios = [ServicioFactory::new()->duracion(30)->create(), ServicioFactory::new()->duracion(30)->create()];

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl($profesional, $servicios))
        ->assertOk()
        ->assertJsonPath('data.duracion_minutos', 60)
        ->assertJsonPath('data.horarios', ['09:00', '09:30', '10:00']);
});

it('excluye los inicios que se cruzan con otra cita de la mascota solo cuando se envía mascota_id', function (): void {
    $profesional = horariosProfesional('09:00', '12:00');
    $mascota = MascotaFactory::new()->conPropietario()->create();
    CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'), 60)
        ->create(['mascota_id' => $mascota->id]);
    $servicio = ServicioFactory::new()->duracion(30)->create();

    expect(horariosConsultados($profesional, [$servicio], ['mascota_id' => $mascota->id]))
        ->toBe(['09:00', '09:30', '11:00', '11:30'])
        ->and(horariosConsultados($profesional, [$servicio]))
        ->toBe(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30']);
});

it('no cuenta como ocupada la cita indicada en excluir_cita_id ni las inasistencias', function (): void {
    $profesional = horariosProfesional('09:00', '12:00');
    $mascota = MascotaFactory::new()->conPropietario()->create();
    $cita = CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->conServicio()
        ->create(['profesional_id' => $profesional->id, 'mascota_id' => $mascota->id]);
    CitaFactory::new()
        ->noAsistio()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 11:30'))
        ->create(['profesional_id' => $profesional->id, 'mascota_id' => $mascota->id]);
    $servicio = ServicioFactory::new()->duracion(30)->create();

    expect(horariosConsultados($profesional, [$servicio], ['mascota_id' => $mascota->id]))
        ->toBe(['09:00', '11:00', '11:30'])
        ->and(horariosConsultados($profesional, [$servicio], ['mascota_id' => $mascota->id, 'excluir_cita_id' => $cita->id]))
        ->toBe(['09:00', '09:30', '10:00', '10:30', '11:00', '11:30']);
});

it('rechaza con 422 un excluir_cita_id inexistente', function (): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl(ProfesionalFactory::new()->create(), [ServicioFactory::new()->create()], ['excluir_cita_id' => 999999]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['excluir_cita_id' => 'La cita a reprogramar no existe o ya no está pendiente ni confirmada.']);
});

it('rechaza con 422 un excluir_cita_id de una cita que ya no está abierta', function (string $estado): void {
    $profesional = horariosProfesional('09:00', '12:00');
    $cita = CitaFactory::new()
        ->{$estado}()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->create(['profesional_id' => $profesional->id]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl($profesional, [ServicioFactory::new()->create()], ['excluir_cita_id' => $cita->id]))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['excluir_cita_id' => 'La cita a reprogramar no existe o ya no está pendiente ni confirmada.']);
})->with(['cancelada', 'noAsistio']);

it('omite las horas ya pasadas cuando la fecha es hoy', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 10:15:00'));
    $profesional = ProfesionalFactory::new()->conHorario([3], '09:00', '12:00')->create();

    expect(horariosConsultados($profesional, [ServicioFactory::new()->duracion(30)->create()], ['fecha' => '2026-11-25']))
        ->toBe(['10:30', '11:00', '11:30']);
});

it('no expone datos de otras citas, mascotas ni propietarios', function (): void {
    $profesional = horariosProfesional('09:00', '12:00');
    $propietario = PropietarioFactory::new()->create(['nombre' => 'PropietarioSecreto']);
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'MascotaSecreta']);
    $cita = CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->create(['profesional_id' => $profesional->id, 'mascota_id' => $mascota->id, 'motivo' => 'MotivoSecreto']);

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl($profesional, [ServicioFactory::new()->create()], ['mascota_id' => $mascota->id]))
        ->assertOk()
        ->assertDontSee($cita->folio)
        ->assertDontSee('PropietarioSecreto')
        ->assertDontSee('MascotaSecreta')
        ->assertDontSee('MotivoSecreto');

    expect(array_keys($respuesta->json('data')))->toBe(['fecha', 'duracion_minutos', 'intervalo_minutos', 'horarios']);
});

it('no aumenta el número de consultas con la cantidad de citas del día', function (): void {
    $profesional = horariosProfesional('08:00', '20:00');
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $usuario = UserFactory::new()->recepcionista()->create();
    $mascota = MascotaFactory::new()->conPropietario()->create();

    $consultas = 0;
    DB::listen(function () use (&$consultas): void {
        $consultas++;
    });

    $contarConsultas = function () use (&$consultas, $usuario, $profesional, $servicio, $mascota): int {
        $consultas = 0;

        $this->actingAs($usuario)
            ->getJson(horariosUrl($profesional, [$servicio], ['mascota_id' => $mascota->id]))
            ->assertOk();

        return $consultas;
    };

    // Primera petición de calentamiento: carga una sola vez el rol del usuario autenticado.
    $contarConsultas();

    CitaFactory::new()->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 09:00'))->conServicio()
        ->create(['profesional_id' => $profesional->id]);
    $conUnaCita = $contarConsultas();

    foreach (['11:00', '13:00', '15:00', '17:00'] as $hora) {
        CitaFactory::new()->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' '.$hora))->conServicio()
            ->create(['profesional_id' => $profesional->id]);
    }
    $conCincoCitas = $contarConsultas();

    expect($conCincoCitas)->toBe($conUnaCita);
});

it('es coherente con el registro: un horario sugerido se agenda y uno excluido se rechaza', function (): void {
    $profesional = horariosProfesional('09:00', '11:00');
    CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->create(['profesional_id' => $profesional->id]);
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();
    $servicio = ServicioFactory::new()->duracion(30)->create();
    $usuario = UserFactory::new()->recepcionista()->create();

    $horarios = $this->actingAs($usuario)
        ->getJson(horariosUrl($profesional, [$servicio], ['mascota_id' => $mascota->id]))
        ->assertOk()
        ->json('data.horarios');

    expect($horarios)->toBe(['09:00']);

    $datos = fn (string $hora): array => [
        'propietario_id' => $propietario->id,
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
        'servicios' => [$servicio->id],
        'inicio' => HORARIOS_FECHA.'T'.$hora,
    ];

    $this->actingAs($usuario)
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), $datos('10:30'))
        ->assertSessionHasErrors('inicio');

    $this->actingAs($usuario)
        ->post(route('portal.citas.store'), $datos($horarios[0]))
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'));

    $this->assertDatabaseHas('citas', ['mascota_id' => $mascota->id, 'inicio' => HORARIOS_FECHA.' 09:00:00']);
});

it('rechaza registrar una cita con un servicio inactivo', function (): void {
    $profesional = ProfesionalFactory::new()->create();
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => $profesional->id,
            'servicios' => [ServicioFactory::new()->inactivo()->create()->id],
            'inicio' => HORARIOS_FECHA.'T10:00',
        ])
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors('servicios.0');

    $this->assertDatabaseCount('citas', 0);
});

it('exige 90 minutos de separación respecto a una cita existente con servicio quirúrgico', function (): void {
    $profesional = horariosProfesional('07:00', '14:00');
    CitaFactory::new()
        ->programadaPara(CarbonImmutable::parse(HORARIOS_FECHA.' 10:00'))
        ->conServicio(ServicioFactory::new()->cirugia()->create())
        ->create(['profesional_id' => $profesional->id]);

    // Cita existente 10:00-10:30: con 90 min de separación quedan libres hasta 08:00 y desde 12:00.
    expect(horariosConsultados($profesional, [ServicioFactory::new()->duracion(30)->create()]))
        ->toBe(['07:00', '07:30', '08:00', '12:00', '12:30', '13:00', '13:30']);
});

it('excluye los horarios a menos de 90 minutos de una cirugía programada del profesional', function (string $rol): void {
    $profesional = horariosProfesional('07:00', '14:00');
    horariosCirugia($profesional, $rol);
    horariosCirugia($profesional, $rol, 'completada', '07:00');
    horariosCirugia(ProfesionalFactory::new()->create(), $rol, 'programada', '13:00');

    // Cirugía 10:00-11:00: con 90 min de separación quedan libres hasta 08:00 y desde 12:30.
    expect(horariosConsultados($profesional, [ServicioFactory::new()->duracion(30)->create()]))
        ->toBe(['07:00', '07:30', '08:00', '12:30', '13:00', '13:30']);
})->with(['como cirujano' => 'cirujano_id', 'como anestesiólogo' => 'anestesiologo_id']);

it('con la clínica 24 horas ofrece y agenda a las 23:30 un servicio de 60 minutos sin jornada definida', function (): void {
    config(['clinica.opera_24_horas' => true]);
    $profesional = ProfesionalFactory::new()->create();
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();
    $servicio = ServicioFactory::new()->duracion(60)->create();
    $usuario = UserFactory::new()->recepcionista()->create();

    $horarios = $this->actingAs($usuario)
        ->getJson(horariosUrl($profesional, [$servicio], ['mascota_id' => $mascota->id]))
        ->assertOk()
        ->assertJsonPath('data.duracion_minutos', 60)
        ->json('data.horarios');

    expect($horarios)->toContain('23:30')
        ->and(end($horarios))->toBe('23:30');

    $this->actingAs($usuario)
        ->post(route('portal.citas.store'), [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => $profesional->id,
            'servicios' => [$servicio->id],
            'inicio' => HORARIOS_FECHA.'T23:30',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.citas.index'));

    $this->assertDatabaseHas('citas', [
        'mascota_id' => $mascota->id,
        'inicio' => HORARIOS_FECHA.' 23:30:00',
        'fin' => '2026-11-27 00:30:00',
    ]);
});

it('rechaza con 422 la consulta de horarios con más de 20 servicios', function (): void {
    $servicios = ServicioFactory::new()->duracion(5)->count(21)->create()->all();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(horariosUrl(ProfesionalFactory::new()->create(), $servicios))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['servicios' => 'Selecciona como máximo 20 servicios.']);
});

it('rechaza registrar una cita con más de 20 servicios', function (): void {
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->conPropietario($propietario)->create();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->from(route('portal.citas.create'))
        ->post(route('portal.citas.store'), [
            'propietario_id' => $propietario->id,
            'mascota_id' => $mascota->id,
            'profesional_id' => ProfesionalFactory::new()->create()->id,
            'servicios' => ServicioFactory::new()->duracion(5)->count(21)->create()->modelKeys(),
            'inicio' => HORARIOS_FECHA.'T10:00',
        ])
        ->assertRedirect(route('portal.citas.create'))
        ->assertSessionHasErrors(['servicios' => 'Selecciona como máximo 20 servicios.']);

    $this->assertDatabaseCount('citas', 0);
});
