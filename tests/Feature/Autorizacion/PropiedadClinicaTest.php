<?php

/**
 * Aislamiento de los datos clínicos entre veterinarios (IDOR).
 *
 * Un veterinario solo puede operar sobre las citas, atenciones, hospitalizaciones
 * y cirugías que le pertenecen. Los accesos a registros ajenos deben responder 404
 * (para no confirmar su existencia) y no alterar ningún dato. Un veterinario sin
 * profesional activo recibe 403 en los controladores clínicos, también sobre los
 * registros que creó mientras estaba activo.
 *
 * También cubre el filtrado del tablero hospitalario por veterinario, las
 * operaciones sobre atenciones cerradas (H-3, H-3a) y la enumeración de
 * atenciones (H-4) y propietarios (H-11) por diferencias de respuesta.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\NotaClinica;
use App\Models\Profesional;
use App\Models\User;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea un profesional activo con usuario Veterinario.
 */
function propiedadVeterinario(): Profesional
{
    return ProfesionalFactory::new()->veterinario()->create();
}

/**
 * Crea una atención abierta con nota clínica v1 que pertenece al profesional indicado.
 */
function propiedadAtencionDe(Profesional $profesional, ?AtencionFactory $factory = null): Atencion
{
    $cita = CitaFactory::new()->completada()->create(['profesional_id' => $profesional->id]);

    return ($factory ?? AtencionFactory::new())->conNotaClinica()->create(['cita_id' => $cita->id]);
}

/**
 * Interna la atención en una cama ocupada; opcionalmente registra un monitoreo con nota de progreso.
 */
function propiedadHospitalizacion(Atencion $atencion, bool $conMonitoreo = false): Hospitalizacion
{
    $hospitalizacion = Hospitalizacion::query()->create([
        'folio' => 'HOS-PROPIEDAD-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHours(5),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);

    if ($conMonitoreo) {
        $hospitalizacion->monitoreos()->create([
            'registrada_por' => $atencion->creado_por,
            'registrada_at' => now()->subHour(),
            'temperatura_c' => 38.5,
            'tratamiento' => 'Fluidoterapia.',
            'nota_progreso' => 'Paciente estable.',
        ]);
    }

    return $hospitalizacion;
}

/**
 * Crea una cirugía programada hace una hora en un quirófano disponible.
 */
function propiedadCirugia(Atencion $atencion, Profesional $cirujano, Profesional $anestesiologo): Cirugia
{
    return CirugiaFactory::new()->create([
        'folio' => 'CIR-PROPIEDAD-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'cirujano_id' => $cirujano->id,
        'anestesiologo_id' => $anestesiologo->id,
        'programada_at' => now()->subHour(),
        'consentimiento_firmado_at' => now()->subDay(),
    ]);
}

/**
 * Datos válidos para registrar la atención de una cita.
 *
 * @return array<string, string>
 */
function propiedadDatosAtencion(): array
{
    return [
        'fecha_atencion' => now()->format('Y-m-d\TH:i'),
        'diagnostico' => 'Otitis externa',
        'nota' => 'Se indica limpieza ótica.',
    ];
}

/**
 * Datos válidos para programar una cirugía de la atención indicada.
 *
 * @return array<string, mixed>
 */
function propiedadDatosCirugia(int $atencionId, Profesional $cirujano): array
{
    return [
        'atencion_id' => $atencionId,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $cirujano->id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'programada_at' => now()->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i'),
        'duracion_minutos' => 60,
        'consentimiento_firmado' => '1',
    ];
}

dataset('veterinario sin profesional activo', [
    'sin profesional' => [fn (): User => UserFactory::new()->veterinario()->create()],
    'con profesional inactivo' => [fn (): User => ProfesionalFactory::new()->veterinario()->inactivo()->create()->user],
]);

describe('veterinario sin profesional activo', function (): void {
    it('rechaza con 403 la agenda clínica', function (User $veterinario): void {
        $this->actingAs($veterinario)
            ->get(route('portal.atenciones.index'))
            ->assertForbidden();
    })->with('veterinario sin profesional activo');

    it('rechaza con 403 el tablero hospitalario', function (User $veterinario): void {
        $this->actingAs($veterinario)
            ->get(route('portal.hospitalizaciones.index'))
            ->assertForbidden();
    })->with('veterinario sin profesional activo');

    it('rechaza con 403 la desinfección de un espacio y lo deja en limpieza', function (User $veterinario): void {
        $espacio = EspacioClinicoFactory::new()->enLimpieza()->create();

        $this->actingAs($veterinario)
            ->post(route('portal.espacios.desinfectar', $espacio))
            ->assertForbidden();

        expect($espacio->fresh()->estado)->toBe('limpieza')
            ->and($espacio->fresh()->desinfectado_por)->toBeNull();
    })->with('veterinario sin profesional activo');
});

describe('expedientes y notas', function (): void {
    it('responde 404 al abrir el expediente de otro veterinario', function (): void {
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario());

        $this->actingAs(propiedadVeterinario()->user)
            ->get(route('portal.atenciones.show', $atencionAjena))
            ->assertNotFound();
    });

    it('responde 404 al agregar una nota a la atención de otro veterinario sin crearla', function (): void {
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario());

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.atenciones.notas.store', $atencionAjena), ['contenido' => 'Nota intrusa'])
            ->assertNotFound();

        expect($atencionAjena->notas()->count())->toBe(1);
        $this->assertDatabaseMissing('notas_clinicas', ['contenido' => 'Nota intrusa']);
    });

    /**
     * Resultado esperado: 404, igual que `AtencionController::ensureCitaCanBeAttended()`,
     * que responde 404 cuando la cita propia ya no admite registro (cancelada o atendida).
     */
    it('responde 404 a una nota nueva sobre una atención cerrada de su propio veterinario', function (): void {
        $profesional = propiedadVeterinario();
        $atencionCerrada = propiedadAtencionDe($profesional, AtencionFactory::new()->cerrada());

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.notas.store', $atencionCerrada), [
                'contenido' => 'Nota tardía',
                'hospitalizacion_recomendada' => '1',
            ])
            ->assertNotFound();

        expect($atencionCerrada->notas()->count())->toBe(1)
            ->and($atencionCerrada->fresh()->hospitalizacion_recomendada)->toBeFalse();
        $this->assertDatabaseMissing('notas_clinicas', ['contenido' => 'Nota tardía']);
    });
});

describe('registro de atenciones', function (): void {
    it('responde 404 al atender la cita de otro veterinario sin crear la atención', function (): void {
        $this->freezeTime();
        $citaAjena = CitaFactory::new()->create(['profesional_id' => propiedadVeterinario()->id]);

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.atenciones.store', $citaAjena), propiedadDatosAtencion())
            ->assertNotFound();

        $this->assertDatabaseCount('atenciones', 0);
        expect($citaAjena->fresh()->estado)->toBe('pendiente');
    });

    it('responde 404 al atender una cita propia cancelada', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $cita = CitaFactory::new()->cancelada()->create(['profesional_id' => $profesional->id]);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.store', $cita), propiedadDatosAtencion())
            ->assertNotFound();

        $this->assertDatabaseCount('atenciones', 0);
    });

    it('responde 404 al atender una cita propia que ya tiene atención', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $cita = CitaFactory::new()->confirmada()->create(['profesional_id' => $profesional->id]);
        AtencionFactory::new()->create(['cita_id' => $cita->id]);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.store', $cita), propiedadDatosAtencion())
            ->assertNotFound();

        $this->assertDatabaseCount('atenciones', 1);
    });
});

describe('hospitalizaciones', function (): void {
    it('responde 404 al internar la atención de otro veterinario', function (): void {
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.hospitalizaciones.store'), [
                'atencion_id' => $atencionAjena->id,
                'espacio_id' => $cama->id,
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('hospitalizaciones', 0);
        expect($cama->fresh()->estado)->toBe('disponible');
    });

    it('responde 404 al monitorear la hospitalización de otro veterinario sin registrar nada', function (): void {
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $hospitalizacion = propiedadHospitalizacion($atencionAjena);

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), [
                'temperatura_c' => 38.2,
                'tratamiento' => 'Antibiótico',
                'nota_progreso' => 'Nota intrusa',
            ])
            ->assertNotFound();

        $this->assertDatabaseCount('monitoreos_hospitalarios', 0);
        expect($atencionAjena->notas()->count())->toBe(1);
    });

    it('responde 404 al dar de alta la hospitalización de otro veterinario', function (): void {
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $hospitalizacion = propiedadHospitalizacion($atencionAjena, conMonitoreo: true);

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.hospitalizaciones.alta', $hospitalizacion))
            ->assertNotFound();

        expect($hospitalizacion->fresh()->estado)->toBe('internada')
            ->and($hospitalizacion->espacio->fresh()->estado)->toBe('ocupado');
    });

    it('rechaza con 403 el monitoreo registrado por un Administrador', function (): void {
        $atencion = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $hospitalizacion = propiedadHospitalizacion($atencion);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), [
                'temperatura_c' => 38.2,
                'tratamiento' => 'Antibiótico',
                'nota_progreso' => 'Nota administrativa',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('monitoreos_hospitalarios', 0);
    });

    it('permite al Administrador dar de alta cualquier hospitalización', function (): void {
        $atencion = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $hospitalizacion = propiedadHospitalizacion($atencion, conMonitoreo: true);
        $administrador = UserFactory::new()->administrador()->create();

        $this->actingAs($administrador)
            ->post(route('portal.hospitalizaciones.alta', $hospitalizacion))
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'hospitalizacion']))
            ->assertSessionHasNoErrors();

        expect($hospitalizacion->fresh()->estado)->toBe('alta')
            ->and($hospitalizacion->fresh()->dada_por)->toBe($administrador->id)
            ->and($hospitalizacion->espacio->fresh()->estado)->toBe('limpieza');
    });
});

describe('cirugías', function (): void {
    it('responde 404 al completar la cirugía de un veterinario no involucrado', function (): void {
        $atencion = propiedadAtencionDe(propiedadVeterinario());
        $cirugia = propiedadCirugia($atencion, propiedadVeterinario(), propiedadVeterinario());

        $this->actingAs(propiedadVeterinario()->user)
            ->post(route('portal.cirugias.completar', $cirugia))
            ->assertNotFound();

        expect($cirugia->fresh()->estado)->toBe('programada')
            ->and($cirugia->espacio->fresh()->estado)->toBe('disponible');
    });

    it('permite completar la cirugía al participante que no es dueño de la atención', function (string $participante): void {
        $cirujano = propiedadVeterinario();
        $anestesiologo = propiedadVeterinario();
        $cirugia = propiedadCirugia(propiedadAtencionDe(propiedadVeterinario()), $cirujano, $anestesiologo);
        $usuario = ($participante === 'cirujano' ? $cirujano : $anestesiologo)->user;

        $this->actingAs($usuario)
            ->post(route('portal.cirugias.completar', $cirugia))
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
            ->assertSessionHasNoErrors();

        expect($cirugia->fresh()->estado)->toBe('completada')
            ->and($cirugia->fresh()->completada_por)->toBe($usuario->id);
    })->with(['cirujano', 'anestesiologo']);

    it('responde 404, antes de validar, al cancelar o reprogramar la cirugía de un veterinario no involucrado', function (string $metodo, string $ruta): void {
        $cirugia = propiedadCirugia(propiedadAtencionDe(propiedadVeterinario()), propiedadVeterinario(), propiedadVeterinario());
        $programadaAt = $cirugia->programada_at->toDateTimeString();

        $this->actingAs(propiedadVeterinario()->user)
            ->{$metodo}(route($ruta, $cirugia))
            ->assertNotFound();

        expect($cirugia->fresh()->estado)->toBe('programada')
            ->and($cirugia->fresh()->programada_at->toDateTimeString())->toBe($programadaAt);
    })->with([
        'cancelar' => ['post', 'portal.cirugias.cancelar'],
        'formulario de reprogramación' => ['get', 'portal.cirugias.reprogramar'],
        'reprogramar' => ['post', 'portal.cirugias.reprogramar.update'],
    ]);

    it('permite cancelar y reprogramar la cirugía al participante que no es dueño de la atención', function (string $participante): void {
        $this->freezeTime();
        $cirujano = propiedadVeterinario();
        $anestesiologo = propiedadVeterinario();
        $cirugia = propiedadCirugia(propiedadAtencionDe(propiedadVeterinario()), $cirujano, $anestesiologo);
        $otraCirugia = propiedadCirugia(propiedadAtencionDe(propiedadVeterinario()), $cirujano, $anestesiologo);
        $usuario = ($participante === 'cirujano' ? $cirujano : $anestesiologo)->user;
        $this->actingAs($usuario);

        $this->get(route('portal.cirugias.reprogramar', $cirugia))->assertOk();
        $this->post(route('portal.cirugias.reprogramar.update', $cirugia), [
            'espacio_id' => $cirugia->espacio_id,
            'cirujano_id' => $cirujano->id,
            'anestesiologo_id' => $anestesiologo->id,
            'programada_at' => now()->addDays(3)->setTime(10, 0)->format('Y-m-d\TH:i'),
            'duracion_minutos' => 60,
            'consentimiento_firmado' => '1',
        ])->assertSessionHasNoErrors();
        $this->post(route('portal.cirugias.cancelar', $otraCirugia), ['motivo_cancelacion' => 'Cancelada por el equipo quirúrgico.'])
            ->assertSessionHasNoErrors();

        expect($cirugia->fresh()->consentimiento_verificado_por)->toBe($usuario->id)
            ->and($otraCirugia->fresh()->cancelada_por)->toBe($usuario->id);
    })->with(['cirujano', 'anestesiologo']);
});

describe('atención inexistente frente a atención ajena (H-4)', function (): void {
    it('responde igual al programar una cirugía con una atención inexistente o ajena', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario());
        $this->actingAs($profesional->user);

        $this->post(route('portal.cirugias.store'), propiedadDatosCirugia($atencionAjena->id, $profesional))
            ->assertNotFound();
        $this->post(route('portal.cirugias.store'), propiedadDatosCirugia(999999, $profesional))
            ->assertNotFound();

        $this->assertDatabaseCount('cirugias', 0);
    });

    it('responde igual al internar con una atención inexistente o ajena', function (): void {
        $profesional = propiedadVeterinario();
        $atencionAjena = propiedadAtencionDe(propiedadVeterinario(), AtencionFactory::new()->hospitalizacionRecomendada());
        $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();
        $this->actingAs($profesional->user);

        $this->post(route('portal.hospitalizaciones.store'), ['atencion_id' => $atencionAjena->id, 'espacio_id' => $cama->id])
            ->assertNotFound();
        $this->post(route('portal.hospitalizaciones.store'), ['atencion_id' => 999999, 'espacio_id' => $cama->id])
            ->assertNotFound();

        $this->assertDatabaseCount('hospitalizaciones', 0);
    });
});

it('no altera las notas ajenas al registrar la nota propia', function (): void {
    $profesional = propiedadVeterinario();
    $atencionPropia = propiedadAtencionDe($profesional);
    $atencionAjena = propiedadAtencionDe(propiedadVeterinario());

    $this->actingAs($profesional->user)
        ->post(route('portal.atenciones.notas.store', $atencionPropia), ['contenido' => 'Evolución favorable'])
        ->assertRedirect(route('portal.atenciones.show', $atencionPropia));

    expect($atencionPropia->notas()->count())->toBe(2)
        ->and($atencionAjena->notas()->count())->toBe(1)
        ->and(NotaClinica::query()->where('contenido', 'Evolución favorable')->value('atencion_id'))->toBe($atencionPropia->id);
});

/**
 * Crea para el veterinario indicado una atención con hospitalización recomendada,
 * una hospitalización internada y una cirugía programada, con nombres de mascota
 * y folios únicos derivados de `$marca` para buscarlos en el HTML.
 *
 * @return array{recomendada: Atencion, hospitalizacion: Hospitalizacion, cirugia: Cirugia}
 */
function propiedadTableroDe(Profesional $profesional, string $marca): array
{
    $recomendada = propiedadAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
    $recomendada->mascota->update(['nombre' => "{$marca}Recomendada"]);

    $hospitalizacion = propiedadHospitalizacion(
        propiedadAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada()),
        conMonitoreo: true,
    );
    $hospitalizacion->update(['folio' => "HOS-{$marca}"]);
    $hospitalizacion->atencion->mascota->update(['nombre' => "{$marca}Internada"]);

    $cirugia = propiedadCirugia(propiedadAtencionDe($profesional), propiedadVeterinario(), propiedadVeterinario());
    $cirugia->update(['folio' => "CIR-{$marca}"]);
    $cirugia->atencion->mascota->update(['nombre' => "{$marca}Quirurgica"]);

    return ['recomendada' => $recomendada, 'hospitalizacion' => $hospitalizacion, 'cirugia' => $cirugia];
}

describe('tablero hospitalario', function (): void {
    it('muestra al veterinario solo sus atenciones, hospitalizaciones y cirugías', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $propio = propiedadTableroDe($profesional, 'TopacioPropio');
        $ajeno = propiedadTableroDe(propiedadVeterinario(), 'ZafiroAjeno');

        $respuesta = $this->actingAs($profesional->user)
            ->get(route('portal.hospitalizaciones.index'))
            ->assertOk()
            ->assertViewHas('admissionAttentions', fn (Collection $atenciones): bool => $atenciones->pluck('id')->all() === [$propio['recomendada']->id])
            ->assertViewHas('surgeryAttentions', fn (Collection $atenciones): bool => $atenciones->pluck('id')->sort()->values()->all() === collect([
                $propio['recomendada']->id,
                $propio['hospitalizacion']->atencion_id,
            ])->sort()->values()->all())
            ->assertViewHas('hospitalizaciones', fn (Collection $hospitalizaciones): bool => $hospitalizaciones->pluck('id')->all() === [$propio['hospitalizacion']->id])
            ->assertViewHas('cirugias', fn (Collection $cirugias): bool => $cirugias->pluck('id')->all() === [$propio['cirugia']->id]);

        /*
         * El tablero solo renderiza la pestaña activa: la de hospitalización
         * muestra la admisión y los internados; la de cirugías, la
         * programación y las cirugías programadas. En ninguna aparece lo ajeno.
         */
        $cirugias = $this->get(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))->assertOk();

        foreach (['Recomendada', 'Internada'] as $sufijo) {
            $respuesta->assertSee("TopacioPropio{$sufijo}")->assertDontSee("ZafiroAjeno{$sufijo}");
        }

        foreach (['Recomendada', 'Quirurgica'] as $sufijo) {
            $cirugias->assertSee("TopacioPropio{$sufijo}")->assertDontSee("ZafiroAjeno{$sufijo}");
        }

        foreach ([$respuesta, $cirugias] as $pestana) {
            $pestana->assertSee($propio['recomendada']->folio)
                ->assertDontSee($ajeno['recomendada']->folio)
                ->assertDontSee($ajeno['hospitalizacion']->atencion->folio)
                ->assertDontSee('HOS-ZafiroAjeno')
                ->assertDontSee('CIR-ZafiroAjeno');
        }

        $respuesta->assertSee('HOS-TopacioPropio');
        $cirugias->assertSee('CIR-TopacioPropio');
    });
});

describe('atención cerrada (H-3)', function (): void {
    it('rechaza programar una cirugía con una atención cerrada propia sin crearla', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $atencionCerrada = propiedadAtencionDe($profesional, AtencionFactory::new()->cerrada());

        $this->actingAs($profesional->user)
            ->post(route('portal.cirugias.store'), propiedadDatosCirugia($atencionCerrada->id, $profesional))
            ->assertSessionHasErrors(['atencion_id' => 'La atención está cerrada y no admite nuevos procedimientos.']);

        $this->assertDatabaseCount('cirugias', 0);
    });

    it('rechaza internar con una atención cerrada propia sin ocupar la cama', function (): void {
        $profesional = propiedadVeterinario();
        $atencionCerrada = propiedadAtencionDe($profesional, AtencionFactory::new()->cerrada()->hospitalizacionRecomendada());
        $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

        $this->actingAs($profesional->user)
            ->post(route('portal.hospitalizaciones.store'), ['atencion_id' => $atencionCerrada->id, 'espacio_id' => $cama->id])
            ->assertSessionHasErrors(['atencion_id' => 'La atención está cerrada y no admite nuevos procedimientos.']);

        $this->assertDatabaseCount('hospitalizaciones', 0);
        expect($cama->fresh()->estado)->toBe('disponible');
    });
});

/**
 * Desactiva el profesional y devuelve su usuario recargado (sin relaciones en caché).
 */
function propiedadDesactivar(Profesional $profesional): User
{
    $profesional->update(['estado' => 'inactivo']);

    return $profesional->user()->firstOrFail();
}

describe('profesional desactivado con registros propios', function (): void {
    it('rechaza con 403 internar su atención y deja la cama disponible', function (): void {
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.hospitalizaciones.store'), ['atencion_id' => $atencion->id, 'espacio_id' => $cama->id])
            ->assertForbidden();

        $this->assertDatabaseCount('hospitalizaciones', 0);
        expect($cama->fresh()->estado)->toBe('disponible');
    });

    it('rechaza con 403 el monitoreo de su hospitalización sin registrar nada', function (): void {
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $hospitalizacion = propiedadHospitalizacion($atencion);

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), [
                'temperatura_c' => 38.2,
                'tratamiento' => 'Antibiótico',
                'nota_progreso' => 'Nota de profesional inactivo',
            ])
            ->assertForbidden();

        $this->assertDatabaseCount('monitoreos_hospitalarios', 0);
        expect($atencion->notas()->count())->toBe(1);
    });

    it('rechaza con 403 el alta de su hospitalización', function (): void {
        $profesional = propiedadVeterinario();
        $hospitalizacion = propiedadHospitalizacion(
            propiedadAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada()),
            conMonitoreo: true,
        );

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.hospitalizaciones.alta', $hospitalizacion))
            ->assertForbidden();

        expect($hospitalizacion->fresh()->estado)->toBe('internada')
            ->and($hospitalizacion->espacio->fresh()->estado)->toBe('ocupado');
    });

    it('rechaza con 403 programar una cirugía de su atención', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional);

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.cirugias.store'), propiedadDatosCirugia($atencion->id, propiedadVeterinario()))
            ->assertForbidden();

        $this->assertDatabaseCount('cirugias', 0);
    });

    it('rechaza con 403 completar la cirugía de su atención', function (): void {
        $profesional = propiedadVeterinario();
        $cirugia = propiedadCirugia(propiedadAtencionDe($profesional), propiedadVeterinario(), propiedadVeterinario());

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.cirugias.completar', $cirugia))
            ->assertForbidden();

        expect($cirugia->fresh()->estado)->toBe('programada')
            ->and($cirugia->espacio->fresh()->estado)->toBe('disponible');
    });

    it('rechaza con 403, antes de validar, cancelar o reprogramar la cirugía de su atención', function (string $metodo, string $ruta): void {
        $profesional = propiedadVeterinario();
        $cirugia = propiedadCirugia(propiedadAtencionDe($profesional), propiedadVeterinario(), propiedadVeterinario());

        $this->actingAs(propiedadDesactivar($profesional))
            ->{$metodo}(route($ruta, $cirugia))
            ->assertForbidden();

        expect($cirugia->fresh()->estado)->toBe('programada');
    })->with([
        'cancelar' => ['post', 'portal.cirugias.cancelar'],
        'formulario de reprogramación' => ['get', 'portal.cirugias.reprogramar'],
        'reprogramar' => ['post', 'portal.cirugias.reprogramar.update'],
    ]);

    it('rechaza con 403 atender su cita sin crear la atención', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $cita = CitaFactory::new()->create(['profesional_id' => $profesional->id]);

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.atenciones.store', $cita), propiedadDatosAtencion())
            ->assertForbidden();

        $this->assertDatabaseCount('atenciones', 0);
        expect($cita->fresh()->estado)->toBe('pendiente');
    });

    it('rechaza con 403 agregar una nota a su atención', function (): void {
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional);

        $this->actingAs(propiedadDesactivar($profesional))
            ->post(route('portal.atenciones.notas.store', $atencion), ['contenido' => 'Nota de profesional inactivo'])
            ->assertForbidden();

        expect($atencion->notas()->count())->toBe(1);
    });

    it('rechaza con 403 abrir el expediente de su atención', function (): void {
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional);

        $this->actingAs(propiedadDesactivar($profesional))
            ->get(route('portal.atenciones.show', $atencion))
            ->assertForbidden();
    });
});

describe('propietario inexistente frente a propietario ajeno (H-11)', function (): void {
    it('responde con el mismo error al programar una cirugía con un propietario inexistente o ajeno', function (): void {
        $this->freezeTime();
        $profesional = propiedadVeterinario();
        $atencion = propiedadAtencionDe($profesional);
        $propietarioAjeno = PropietarioFactory::new()->create();
        $this->actingAs($profesional->user);

        $this->post(route('portal.cirugias.store'), [
            ...propiedadDatosCirugia($atencion->id, $profesional),
            'propietario_id' => $propietarioAjeno->id,
        ])->assertSessionHasErrors('propietario_id');
        $errorAjeno = session('errors')->get('propietario_id');

        $this->post(route('portal.cirugias.store'), [
            ...propiedadDatosCirugia($atencion->id, $profesional),
            'propietario_id' => 999999,
        ])->assertSessionHasErrors('propietario_id');
        $errorInexistente = session('errors')->get('propietario_id');

        expect($errorInexistente)->toBe($errorAjeno)
            ->and($errorAjeno)->toBe(['El consentimiento debe corresponder al propietario de la atención.']);
        $this->assertDatabaseCount('cirugias', 0);
    });
});
