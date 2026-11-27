<?php

/**
 * Administración de bloqueos de agenda (`portal.bloqueos-agenda.*`, solo
 * Administrador; la matriz de roles está en `Autorizacion/MatrizRolesTest`).
 *
 * - `BloqueoAgendaRequest`: alcance profesional/clínica, intervalo
 *   `Y-m-d\TH:i` con fin posterior al inicio, fin futuro solo al crear y
 *   duración máxima de 366 días.
 * - `BloqueoAgendaService`: alta, edición y eliminación auditadas, y
 *   `afectaciones()`, que lista (sin cancelar) las citas que ocupan la agenda
 *   y las cirugías programadas que se cruzan con el bloqueo.
 * - Integración con la agenda: el bloqueo (o el cierre de clínica) impide
 *   agendar con `portal.citas.store` y desaparece de `horarios-disponibles`;
 *   eliminarlo libera el horario.
 *
 * Hoy es miércoles 2026-11-25 07:00; 2026-12-01 es martes.
 */

use App\Models\Auditoria;
use App\Models\BloqueoAgenda;
use App\Models\Cirugia;
use App\Models\Cita;
use App\Models\Profesional;
use App\Services\BloqueoAgendaService;
use Carbon\CarbonImmutable;
use Database\Factories\BloqueoAgendaFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Datos válidos de un bloqueo de profesional el 2026-12-01 de 10:00 a 12:00.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function bloqueoDatos(?Profesional $profesional = null, array $cambios = []): array
{
    return array_merge([
        'alcance' => 'profesional',
        'profesional_id' => ($profesional ?? ProfesionalFactory::new()->create())->id,
        'inicio' => '2026-12-01T10:00',
        'fin' => '2026-12-01T12:00',
        'motivo' => 'Capacitación externa',
    ], $cambios);
}

/**
 * Bloqueo del 2026-12-01 de 10:00 a 12:00 del profesional indicado o, sin
 * profesional, de toda la clínica.
 */
function bloqueoExistente(?Profesional $profesional): BloqueoAgenda
{
    $factory = BloqueoAgendaFactory::new()->entre(
        CarbonImmutable::parse('2026-12-01 10:00'),
        CarbonImmutable::parse('2026-12-01 12:00'),
    );

    return ($profesional === null ? $factory->global() : $factory->paraProfesional($profesional))->create();
}

/**
 * Cita de 30 minutos del profesional en la hora indicada del 2026-12-01.
 */
function bloqueoCita(Profesional $profesional, string $hora, ?Closure $estado = null): Cita
{
    $factory = CitaFactory::new()
        ->state(['profesional_id' => $profesional->id])
        ->programadaPara(CarbonImmutable::parse('2026-12-01 '.$hora));

    return ($estado === null ? $factory : $estado($factory))->create();
}

/**
 * Cirugía de la duración indicada el 2026-12-01 en la que el profesional
 * participa en el rol indicado (`cirujano_id` o `anestesiologo_id`).
 */
function bloqueoCirugia(Profesional $profesional, string $rol, string $hora, int $duracion = 60, string $estado = 'programada'): Cirugia
{
    return CirugiaFactory::new()->create([
        $rol => $profesional->id,
        'programada_at' => CarbonImmutable::parse('2026-12-01 '.$hora),
        'duracion_minutos' => $duracion,
        'estado' => $estado,
    ]);
}

/**
 * Ids de las citas y cirugías afectadas por el bloqueo.
 *
 * @return array{citas: list<int>, cirugias: list<int>}
 */
function bloqueoAfectados(BloqueoAgenda $bloqueo): array
{
    $afectaciones = app(BloqueoAgendaService::class)->afectaciones($bloqueo);

    return [
        'citas' => $afectaciones['citas']->pluck('id')->all(),
        'cirugias' => $afectaciones['cirugias']->pluck('id')->all(),
    ];
}

/**
 * Datos de `portal.citas.store` para una cita de 30 minutos a las 10:30 del
 * 2026-12-01 con el profesional indicado.
 *
 * @return array<string, mixed>
 */
function bloqueoDatosCita(Profesional $profesional): array
{
    $mascota = MascotaFactory::new()->conPropietario()->create();

    return [
        'propietario_id' => $mascota->propietarios()->firstOrFail()->id,
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
        'servicios' => [ServicioFactory::new()->duracion(30)->create()->id],
        'inicio' => '2026-12-01T10:30',
    ];
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
    $this->administrador = UserFactory::new()->administrador()->create();
});

describe('validación', function (): void {
    it('rechaza el alta sin crear el bloqueo', function (Closure $cambios, string $campo): void {
        $this->actingAs($this->administrador)
            ->from(route('portal.bloqueos-agenda.create'))
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos(null, $cambios()))
            ->assertRedirect(route('portal.bloqueos-agenda.create'))
            ->assertSessionHasErrors($campo);

        $this->assertDatabaseCount('bloqueos_agenda', 0);
    })->with([
        'alcance inválido' => [fn (): array => ['alcance' => 'sucursal'], 'alcance'],
        'profesional sin profesional_id' => [fn (): array => ['profesional_id' => null], 'profesional_id'],
        'profesional inexistente' => [fn (): array => ['profesional_id' => 999999], 'profesional_id'],
        'clínica con profesional_id' => [fn (): array => ['alcance' => 'clinica'], 'profesional_id'],
        'fin igual al inicio' => [fn (): array => ['fin' => '2026-12-01T10:00'], 'fin'],
        'fin anterior al inicio' => [fn (): array => ['fin' => '2026-12-01T09:00'], 'fin'],
        'más de 366 días' => [fn (): array => ['fin' => '2027-12-02T10:01'], 'fin'],
        'fin pasado' => [fn (): array => ['inicio' => '2026-11-20T10:00', 'fin' => '2026-11-24T10:00'], 'fin'],
        'inicio sin formato datetime-local' => [fn (): array => ['inicio' => '2026-12-01 10:00'], 'inicio'],
        'fin con segundos' => [fn (): array => ['fin' => '2026-12-01T12:00:00'], 'fin'],
        'motivo de más de 255 caracteres' => [fn (): array => ['motivo' => str_repeat('a', 256)], 'motivo'],
    ]);

    it('acepta un bloqueo de exactamente 366 días', function (): void {
        $this->actingAs($this->administrador)
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos(null, ['fin' => '2027-12-02T10:00']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('bloqueos_agenda', 1);
    });

    it('acepta en el alta un bloqueo en curso que empezó en el pasado', function (): void {
        $this->actingAs($this->administrador)
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos(null, ['inicio' => '2026-11-24T08:00', 'fin' => '2026-11-26T08:00']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseCount('bloqueos_agenda', 1);
    });

    it('permite editar un bloqueo ya vencido', function (): void {
        $bloqueo = BloqueoAgendaFactory::new()
            ->entre(CarbonImmutable::parse('2026-11-20 10:00'), CarbonImmutable::parse('2026-11-20 12:00'))
            ->create();

        $this->actingAs($this->administrador)
            ->put(route('portal.bloqueos-agenda.update', $bloqueo), bloqueoDatos($bloqueo->profesional()->firstOrFail(), [
                'inicio' => '2026-11-20T10:00',
                'fin' => '2026-11-20T13:00',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.bloqueos-agenda.edit', $bloqueo));

        expect($bloqueo->fresh()->fin->format('Y-m-d H:i'))->toBe('2026-11-20 13:00');
    });
});

describe('persistencia y auditoría', function (): void {
    it('registra un bloqueo de profesional, redirige a su edición y lo audita sin el motivo', function (): void {
        $profesional = ProfesionalFactory::new()->create();

        $respuesta = $this->actingAs($this->administrador)
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos($profesional));

        $bloqueo = BloqueoAgenda::query()->sole();
        $respuesta->assertRedirect(route('portal.bloqueos-agenda.edit', $bloqueo))
            ->assertSessionHas('success');

        expect($bloqueo->only(['profesional_id', 'motivo', 'creado_por']))->toBe([
            'profesional_id' => $profesional->id,
            'motivo' => 'Capacitación externa',
            'creado_por' => $this->administrador->id,
        ])
            ->and($bloqueo->inicio->format('Y-m-d H:i'))->toBe('2026-12-01 10:00')
            ->and($bloqueo->fin->format('Y-m-d H:i'))->toBe('2026-12-01 12:00');

        $auditoria = Auditoria::query()->where('accion', 'bloqueo_agenda_registrado')->sole();
        expect($auditoria->only(['user_id', 'entidad', 'entidad_id']))->toBe([
            'user_id' => $this->administrador->id,
            'entidad' => 'bloqueo_agenda',
            'entidad_id' => $bloqueo->id,
        ])
            ->and($auditoria->datos_nuevos)->toBe([
                'profesional_id' => $profesional->id,
                'inicio' => '2026-12-01 10:00',
                'fin' => '2026-12-01 12:00',
            ]);
    });

    it('registra un cierre de clínica sin profesional y con motivo vacío como nulo', function (): void {
        $this->actingAs($this->administrador)
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos(null, [
                'alcance' => 'clinica',
                'profesional_id' => null,
                'motivo' => '   ',
            ]))
            ->assertSessionHasNoErrors();

        expect(BloqueoAgenda::query()->sole()->only(['profesional_id', 'motivo']))
            ->toBe(['profesional_id' => null, 'motivo' => null]);
    });

    it('convierte un bloqueo de profesional en cierre de clínica y audita los campos cambiados y el resumen anterior y nuevo', function (): void {
        $bloqueo = bloqueoExistente(ProfesionalFactory::new()->create());
        $profesionalAnterior = $bloqueo->profesional_id;

        $this->actingAs($this->administrador)
            ->put(route('portal.bloqueos-agenda.update', $bloqueo), bloqueoDatos(null, [
                'alcance' => 'clinica',
                'profesional_id' => null,
                'fin' => '2026-12-01T13:00',
                'motivo' => $bloqueo->motivo,
            ]))
            ->assertRedirect(route('portal.bloqueos-agenda.edit', $bloqueo))
            ->assertSessionHas('success');

        $bloqueo->refresh();
        expect($bloqueo->profesional_id)->toBeNull()
            ->and($bloqueo->fin->format('Y-m-d H:i'))->toBe('2026-12-01 13:00');

        $auditoria = Auditoria::query()->where('accion', 'bloqueo_agenda_actualizado')->sole();
        expect($auditoria->entidad_id)->toBe($bloqueo->id)
            ->and($auditoria->datos_nuevos['campos'])->toEqualCanonicalizing(['profesional_id', 'fin'])
            ->and($auditoria->datos_anteriores)->toBe([
                'profesional_id' => $profesionalAnterior,
                'inicio' => '2026-12-01 10:00',
                'fin' => '2026-12-01 12:00',
            ])
            ->and(collect($auditoria->datos_nuevos)->except('campos')->all())->toBe([
                'profesional_id' => null,
                'inicio' => '2026-12-01 10:00',
                'fin' => '2026-12-01 13:00',
            ]);
    });

    it('no audita una edición sin cambios', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);

        $this->actingAs($this->administrador)
            ->put(route('portal.bloqueos-agenda.update', $bloqueo), bloqueoDatos($profesional, ['motivo' => $bloqueo->motivo]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseMissing('auditoria', ['accion' => 'bloqueo_agenda_actualizado']);
    });

    it('elimina el bloqueo y audita el intervalo y si tenía motivo, sin su texto', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);

        $this->actingAs($this->administrador)
            ->delete(route('portal.bloqueos-agenda.destroy', $bloqueo))
            ->assertRedirect(route('portal.bloqueos-agenda.index'))
            ->assertSessionHas('success');

        $this->assertModelMissing($bloqueo);

        $auditoria = Auditoria::query()->where('accion', 'bloqueo_agenda_eliminado')->sole();
        expect($auditoria->entidad_id)->toBe($bloqueo->id)
            ->and($auditoria->user_id)->toBe($this->administrador->id)
            ->and($auditoria->datos_anteriores)->toBe([
                'profesional_id' => $profesional->id,
                'inicio' => '2026-12-01 10:00',
                'fin' => '2026-12-01 12:00',
                'motivo_registrado' => true,
            ])
            ->and($auditoria->datos_nuevos)->toBeNull();
    });
});

describe('afectaciones', function (): void {
    it('lista las citas del profesional que ocupan la agenda y se cruzan con el bloqueo', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);

        $pendiente = bloqueoCita($profesional, '10:00');
        $confirmada = bloqueoCita($profesional, '11:45', fn (CitaFactory $factory) => $factory->confirmada());
        $completada = bloqueoCita($profesional, '10:30', fn (CitaFactory $factory) => $factory->completada());
        $iniciaAntes = bloqueoCita($profesional, '09:45');
        bloqueoCita($profesional, '10:15', fn (CitaFactory $factory) => $factory->cancelada());
        bloqueoCita($profesional, '11:00', fn (CitaFactory $factory) => $factory->noAsistio());
        bloqueoCita($profesional, '09:30');
        bloqueoCita($profesional, '12:00');
        bloqueoCita(ProfesionalFactory::new()->create(), '10:00');

        $participante = bloqueoCita(ProfesionalFactory::new()->create(), '11:00');
        $participante->profesionales()->attach($profesional->id, ['responsable' => false]);

        expect(bloqueoAfectados($bloqueo)['citas'])
            ->toBe([$iniciaAntes->id, $pendiente->id, $completada->id, $participante->id, $confirmada->id]);
    });

    it('lista las cirugías programadas del cirujano o del anestesiólogo que se cruzan con el bloqueo', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);

        $iniciaAntes = bloqueoCirugia($profesional, 'cirujano_id', '08:00', 180);
        $comoCirujano = bloqueoCirugia($profesional, 'cirujano_id', '10:30');
        $comoAnestesiologo = bloqueoCirugia($profesional, 'anestesiologo_id', '11:30');
        bloqueoCirugia($profesional, 'cirujano_id', '08:00', 120);
        bloqueoCirugia($profesional, 'cirujano_id', '12:00');
        bloqueoCirugia($profesional, 'cirujano_id', '10:00', 60, 'cancelada');
        bloqueoCirugia($profesional, 'anestesiologo_id', '11:00', 60, 'completada');
        bloqueoCirugia(ProfesionalFactory::new()->create(), 'cirujano_id', '10:00');

        expect(bloqueoAfectados($bloqueo)['cirugias'])
            ->toBe([$iniciaAntes->id, $comoCirujano->id, $comoAnestesiologo->id]);
    });

    it('incluye las citas y cirugías de todos los profesionales en un cierre de clínica', function (): void {
        $bloqueo = bloqueoExistente(null);
        $cita = bloqueoCita(ProfesionalFactory::new()->create(), '10:00');
        $otraCita = bloqueoCita(ProfesionalFactory::new()->create(), '11:00');
        $cirugia = bloqueoCirugia(ProfesionalFactory::new()->create(), 'cirujano_id', '10:30');
        bloqueoCita(ProfesionalFactory::new()->create(), '13:00');

        expect(bloqueoAfectados($bloqueo))->toBe([
            'citas' => [$cita->id, $otraCita->id],
            'cirugias' => [$cirugia->id],
        ]);
    });

    it('muestra las afectaciones al registrar el bloqueo sin cancelar nada', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $cita = CitaFactory::new()
            ->state([
                'profesional_id' => $profesional->id,
                'mascota_id' => MascotaFactory::new()->conPropietario()->state(['nombre' => 'Canela Afectada']),
            ])
            ->programadaPara(CarbonImmutable::parse('2026-12-01 10:30'))
            ->create();
        $cirugia = bloqueoCirugia($profesional, 'anestesiologo_id', '11:00');

        $this->actingAs($this->administrador)
            ->followingRedirects()
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos($profesional))
            ->assertOk()
            ->assertSee('Citas y cirugías afectadas')
            ->assertSee('Canela Afectada')
            ->assertSee($cita->propietario()->firstOrFail()->nombre)
            ->assertSee(route('portal.citas.reprogramar', $cita), false)
            ->assertSee(route('portal.hospitalizaciones.index'), false)
            ->assertSee('Cirugías programadas (1)');

        expect($cita->fresh()->estado)->toBe('pendiente')
            ->and($cirugia->fresh()->estado)->toBe('programada');
    });

    it('no ofrece reprogramar una cita completada', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);
        $cita = bloqueoCita($profesional, '10:00', fn (CitaFactory $factory) => $factory->completada());

        $this->actingAs($this->administrador)
            ->get(route('portal.bloqueos-agenda.edit', $bloqueo))
            ->assertOk()
            ->assertSee('Citas (1)')
            ->assertDontSee(route('portal.citas.reprogramar', $cita), false);
    });

    it('escapa los datos de la mascota y del propietario', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);
        CitaFactory::new()
            ->state([
                'profesional_id' => $profesional->id,
                'mascota_id' => MascotaFactory::new()->conPropietario()->state(['nombre' => '<script>alert(1)</script>']),
            ])
            ->programadaPara(CarbonImmutable::parse('2026-12-01 10:00'))
            ->create();

        $this->actingAs($this->administrador)
            ->get(route('portal.bloqueos-agenda.edit', $bloqueo))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    });

    it('recalcula las afectaciones al editar el intervalo', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);
        $temprana = bloqueoCita($profesional, '10:00');
        $tarde = bloqueoCita($profesional, '15:00');

        expect(bloqueoAfectados($bloqueo)['citas'])->toBe([$temprana->id]);

        $this->actingAs($this->administrador)
            ->put(route('portal.bloqueos-agenda.update', $bloqueo), bloqueoDatos($profesional, [
                'inicio' => '2026-12-01T14:00',
                'fin' => '2026-12-01T16:00',
            ]))
            ->assertSessionHasNoErrors();

        expect(bloqueoAfectados($bloqueo->fresh())['citas'])->toBe([$tarde->id]);
    });
});

describe('integración con la agenda', function (): void {
    it('impide agendar en el bloqueo y libera el horario al eliminarlo', function (): void {
        $profesional = ProfesionalFactory::new()->create();
        $bloqueo = bloqueoExistente($profesional);
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $datosCita = bloqueoDatosCita($profesional);

        $this->actingAs($recepcionista)
            ->post(route('portal.citas.store'), $datosCita)
            ->assertSessionHasErrors(['inicio' => 'La agenda del profesional está bloqueada en ese horario.']);
        $this->assertDatabaseCount('citas', 0);

        $this->actingAs($this->administrador)
            ->delete(route('portal.bloqueos-agenda.destroy', $bloqueo))
            ->assertSessionHasNoErrors();

        $this->actingAs($recepcionista)
            ->post(route('portal.citas.store'), $datosCita)
            ->assertSessionHasNoErrors();
        $this->assertDatabaseCount('citas', 1);
    });

    it('un cierre de clínica impide agendar a cualquier profesional', function (): void {
        $this->actingAs($this->administrador)
            ->post(route('portal.bloqueos-agenda.store'), bloqueoDatos(null, ['alcance' => 'clinica', 'profesional_id' => null]))
            ->assertSessionHasNoErrors();
        $recepcionista = UserFactory::new()->recepcionista()->create();

        foreach (ProfesionalFactory::new()->count(2)->create() as $profesional) {
            $this->actingAs($recepcionista)
                ->post(route('portal.citas.store'), bloqueoDatosCita($profesional))
                ->assertSessionHasErrors(['inicio' => 'La agenda del profesional está bloqueada en ese horario.']);
        }

        $this->assertDatabaseCount('citas', 0);
    });

    it('un cierre de clínica retira sus horarios de la consulta de horarios disponibles', function (): void {
        bloqueoExistente(null);
        $profesional = ProfesionalFactory::new()->conHorario([2], '09:00', '13:00')->create();

        $horarios = $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->getJson(route('portal.citas.horarios-disponibles', [
                'profesional_id' => $profesional->id,
                'fecha' => '2026-12-01',
                'servicios' => [ServicioFactory::new()->duracion(30)->create()->id],
            ]))
            ->assertOk()
            ->json('data.horarios');

        expect($horarios)->toBe(['09:00', '09:30', '12:00', '12:30']);
    });
});

describe('listado', function (): void {
    it('filtra por profesional, por cierres de clínica y por vigencia', function (): void {
        $profesional = ProfesionalFactory::new()->create(['nombre' => 'Lucía', 'apellido' => 'Filtrada']);
        $otro = ProfesionalFactory::new()->create(['nombre' => 'Mario', 'apellido' => 'Ajeno']);
        bloqueoExistente($profesional)->update(['motivo' => 'Motivo propio']);
        bloqueoExistente($otro)->update(['motivo' => 'Motivo ajeno']);
        bloqueoExistente(null)->update(['motivo' => 'Motivo clínica']);
        BloqueoAgendaFactory::new()->paraProfesional($profesional)
            ->entre(CarbonImmutable::parse('2026-11-20 10:00'), CarbonImmutable::parse('2026-11-20 12:00'))
            ->create(['motivo' => 'Motivo vencido']);

        $this->actingAs($this->administrador);

        $this->get(route('portal.bloqueos-agenda.index'))
            ->assertOk()
            ->assertSeeInOrder(['Motivo propio', 'Motivo ajeno', 'Motivo clínica'])
            ->assertDontSee('Motivo vencido');

        $this->get(route('portal.bloqueos-agenda.index', ['profesional' => $profesional->id, 'vigencia' => 'todos']))
            ->assertOk()
            ->assertSee(['Motivo propio', 'Motivo vencido'])
            ->assertDontSee(['Motivo ajeno', 'Motivo clínica']);

        $this->get(route('portal.bloqueos-agenda.index', ['profesional' => 'clinica']))
            ->assertOk()
            ->assertSee('Motivo clínica')
            ->assertDontSee(['Motivo propio', 'Motivo ajeno']);
    });

    it('rechaza un filtro de profesional inválido', function (): void {
        $this->actingAs($this->administrador)
            ->get(route('portal.bloqueos-agenda.index', ['profesional' => 'todos; drop']))
            ->assertSessionHasErrors('profesional');
    });

    it('no hace consultas adicionales por cada bloqueo del listado', function (): void {
        $consultasDelListado = function (int $cantidad): int {
            BloqueoAgenda::query()->delete();

            BloqueoAgendaFactory::new()->count($cantidad)
                ->state(fn (): array => ['creado_por' => UserFactory::new()->administrador()->create()->id])
                ->create();
            BloqueoAgendaFactory::new()->global()->create();

            DB::flushQueryLog();
            DB::enableQueryLog();

            $this->actingAs($this->administrador->fresh())
                ->get(route('portal.bloqueos-agenda.index'))
                ->assertOk()
                ->assertSee('Registrado por');

            DB::disableQueryLog();

            return count(DB::getQueryLog());
        };

        expect($consultasDelListado(5))->toBe($consultasDelListado(2));
    });

    it('carga las afectaciones de la edición sin consultas por registro', function (): void {
        $bloqueo = bloqueoExistente(null);
        $profesionales = ProfesionalFactory::new()->count(3)->create();
        $profesionales->each(fn (Profesional $profesional, int $indice) => bloqueoCita($profesional, ['10:00', '10:30', '11:00'][$indice]));
        $profesionales->each(fn (Profesional $profesional) => bloqueoCirugia($profesional, 'cirujano_id', '10:30'));

        $this->actingAs($this->administrador)
            ->get(route('portal.bloqueos-agenda.edit', $bloqueo))
            ->assertOk()
            ->assertSee('Citas (3)')
            ->assertSee('Cirugías programadas (3)');
    });
});
