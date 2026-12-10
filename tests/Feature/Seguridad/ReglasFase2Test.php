<?php

/**
 * Reglas de seguridad e integridad corregidas en la fase 2 (lote A).
 *
 * - H-1 / H-4: el Administrador (sin profesional) conserva el acceso a la
 *   desinfección, la programación de cirugías y el ingreso hospitalario.
 * - H-3: el monitoreo de una hospitalización cuya atención está cerrada se rechaza;
 *   el alta y el cierre de cirugía siguen permitidos (decisión caracterizada).
 * - H-3a: `ClinicaService::appendNote()` revalida en base de datos que la atención
 *   siga abierta aunque reciba una instancia obsoleta.
 * - H-3b: la recomendación de hospitalización solo cambia si la nota la envía.
 * - H-5: un usuario activo sin rol no puede iniciar sesión.
 * - H-6: el limitador `login` aplica 5/min por email+IP y 20/min por IP.
 * - H-7: la contraseña de la cuenta del profesional exige 12 caracteres y confirmación.
 * - H-9: el historial del expediente muestra las atenciones de otros veterinarios
 *   sobre la misma mascota sin abrirles el acceso a ellas.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\Mascota;
use App\Models\NotaClinica;
use App\Models\Profesional;
use App\Models\User;
use App\Services\ClinicaService;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea una atención con nota clínica v1 que pertenece al profesional indicado.
 */
function fase2AtencionDe(Profesional $profesional, ?AtencionFactory $factory = null): Atencion
{
    $cita = CitaFactory::new()->completada()->create(['profesional_id' => $profesional->id]);

    return ($factory ?? AtencionFactory::new())->conNotaClinica()->create(['cita_id' => $cita->id]);
}

/**
 * Interna la atención en una cama ocupada hace cinco horas; opcionalmente con un monitoreo previo.
 */
function fase2Hospitalizacion(Atencion $atencion, bool $conMonitoreo = false): Hospitalizacion
{
    $hospitalizacion = Hospitalizacion::query()->create([
        'folio' => 'HOS-FASE2-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHours(5),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);

    if ($conMonitoreo) {
        $hospitalizacion->monitoreos()->create([
            'registrada_por' => $atencion->creado_por,
            'registrada_at' => now()->subHours(5),
            'temperatura_c' => 38.5,
            'tratamiento' => 'Fluidoterapia.',
            'nota_progreso' => 'Paciente estable.',
        ]);
    }

    return $hospitalizacion;
}

/**
 * Datos válidos de un monitoreo hospitalario.
 *
 * @return array{temperatura_c: float, tratamiento: string, nota_progreso: string}
 */
function fase2DatosMonitoreo(): array
{
    return [
        'temperatura_c' => 38.2,
        'tratamiento' => 'Antibiótico',
        'nota_progreso' => 'Nota de monitoreo tardía',
    ];
}

/**
 * Horario semanal con los siete días inactivos, requerido al editar un profesional.
 *
 * @return array<int, array{activo: string, hora_inicio: string, hora_fin: string}>
 */
function fase2HorarioVacio(): array
{
    return collect(range(1, 7))
        ->mapWithKeys(fn (int $dia): array => [$dia => ['activo' => '0', 'hora_inicio' => '', 'hora_fin' => '']])
        ->all();
}

/**
 * Envía un intento fallido con el email indicado desde la IP indicada.
 */
function fase2IntentoLogin(TestCase $prueba, string $email, string $ip): TestResponse
{
    return $prueba->withServerVariables(['REMOTE_ADDR' => $ip])
        ->from(route('login'))
        ->post(route('login.store'), ['email' => $email, 'password' => 'incorrecta']);
}

/**
 * Crea sobre la mascota una atención sin cita del profesional, con nota v1.
 */
function fase2AtencionSobre(Mascota $mascota, Profesional $profesional): Atencion
{
    return AtencionFactory::new()->sinCita()->conNotaClinica('Nota inicial')->create([
        'mascota_id' => $mascota->id,
        'profesional_id' => $profesional->id,
    ]);
}

describe('Administrador sin profesional (H-1, H-4)', function (): void {
    it('desinfecta un espacio en limpieza', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $espacio = EspacioClinicoFactory::new()->enLimpieza()->create();

        $this->actingAs($administrador)
            ->post(route('portal.espacios.desinfectar', $espacio))
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))
            ->assertSessionHasNoErrors();

        expect($espacio->fresh()->estado)->toBe('disponible')
            ->and($espacio->fresh()->desinfectado_por)->toBe($administrador->id);
    });

    it('programa la cirugía de la atención de un veterinario', function (): void {
        $this->freezeTime();
        $administrador = UserFactory::new()->administrador()->create();
        $atencion = fase2AtencionDe(ProfesionalFactory::new()->veterinario()->create());
        $quirofano = EspacioClinicoFactory::new()->quirofano()->create();

        $this->actingAs($administrador)
            ->post(route('portal.cirugias.store'), [
                'atencion_id' => $atencion->id,
                'espacio_id' => $quirofano->id,
                'cirujano_id' => ProfesionalFactory::new()->veterinario()->create()->id,
                'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
                'programada_at' => now()->addDays(2)->setTime(10, 0)->format('Y-m-d\TH:i'),
                'duracion_minutos' => 60,
                'consentimiento_firmado' => '1',
            ])
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cirugias', [
            'atencion_id' => $atencion->id,
            'espacio_id' => $quirofano->id,
            'estado' => 'programada',
            'consentimiento_verificado_por' => $administrador->id,
        ]);
    });

    it('interna la atención de un veterinario y ocupa la cama', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $atencion = fase2AtencionDe(
            ProfesionalFactory::new()->veterinario()->create(),
            AtencionFactory::new()->hospitalizacionRecomendada(),
        );
        $cama = EspacioClinicoFactory::new()->hospitalizacion()->create();

        $this->actingAs($administrador)
            ->post(route('portal.hospitalizaciones.store'), ['atencion_id' => $atencion->id, 'espacio_id' => $cama->id])
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'hospitalizacion']))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('hospitalizaciones', [
            'atencion_id' => $atencion->id,
            'espacio_id' => $cama->id,
            'estado' => 'internada',
            'ingresada_por' => $administrador->id,
        ]);
        expect($cama->fresh()->estado)->toBe('ocupado');
    });
});

describe('hospitalización con atención cerrada (H-3)', function (): void {
    it('rechaza el monitoreo sin registrar el monitoreo ni la nota de progreso', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = fase2AtencionDe($profesional, AtencionFactory::new()->cerrada()->hospitalizacionRecomendada());
        $hospitalizacion = fase2Hospitalizacion($atencion);

        $this->actingAs($profesional->user)
            ->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), fase2DatosMonitoreo())
            ->assertSessionHasErrors(['hospitalizacion' => 'La atención está cerrada y no admite nuevas notas de monitoreo.']);

        $this->assertDatabaseCount('monitoreos_hospitalarios', 0);
        expect($atencion->notas()->count())->toBe(1);
        $this->assertDatabaseMissing('notas_clinicas', ['contenido' => 'Nota de monitoreo tardía']);
    });

    /**
     * Caracterización: el alta libera la cama aunque la atención ya esté cerrada.
     */
    it('permite dar de alta la hospitalización', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = fase2AtencionDe($profesional, AtencionFactory::new()->cerrada()->hospitalizacionRecomendada());
        $hospitalizacion = fase2Hospitalizacion($atencion, conMonitoreo: true);

        $this->actingAs($profesional->user)
            ->post(route('portal.hospitalizaciones.alta', $hospitalizacion))
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'hospitalizacion']))
            ->assertSessionHasNoErrors();

        expect($hospitalizacion->fresh()->estado)->toBe('alta')
            ->and($hospitalizacion->espacio->fresh()->estado)->toBe('limpieza');
    });

    /**
     * Caracterización: una cirugía ya programada puede cerrarse aunque la atención esté cerrada.
     */
    it('permite completar una cirugía programada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = fase2AtencionDe($profesional, AtencionFactory::new()->cerrada());
        $cirugia = Cirugia::query()->create([
            'folio' => 'CIR-FASE2-'.$atencion->id,
            'atencion_id' => $atencion->id,
            'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
            'cirujano_id' => $profesional->id,
            'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
            'propietario_id' => $atencion->propietario_id,
            'programada_at' => now()->subHour(),
            'duracion_minutos' => 60,
            'estado' => 'programada',
            'consentimiento_firmado_at' => now()->subDay(),
            'consentimiento_verificado_por' => $atencion->creado_por,
        ]);

        $this->actingAs($profesional->user)
            ->post(route('portal.cirugias.completar', $cirugia))
            ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
            ->assertSessionHasNoErrors();

        expect($cirugia->fresh()->estado)->toBe('completada')
            ->and($cirugia->espacio->fresh()->estado)->toBe('limpieza');
    });
});

describe('recomendación de hospitalización en notas (H-3b)', function (): void {
    it('ajusta la recomendación solo cuando la nota la envía', function (bool $inicial, array $campo, bool $esperado): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = fase2AtencionDe($profesional, AtencionFactory::new()->state(['hospitalizacion_recomendada' => $inicial]));

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.notas.store', $atencion), ['contenido' => 'Evolución del paciente', ...$campo])
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasNoErrors();

        expect($atencion->fresh()->hospitalizacion_recomendada)->toBe($esperado)
            ->and($atencion->notas()->count())->toBe(2);
    })->with([
        'sin la clave conserva la recomendación' => [true, [], true],
        "con '0' la desmarca" => [true, ['hospitalizacion_recomendada' => '0'], false],
        "con '1' la marca" => [false, ['hospitalizacion_recomendada' => '1'], true],
    ]);
});

it('rechaza en ClinicaService una nota sobre una atención obsoleta que ya se cerró (H-3a)', function (): void {
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    $atencionObsoleta = fase2AtencionDe($profesional);
    Atencion::query()->whereKey($atencionObsoleta->id)->update(['estado' => 'cerrada']);

    expect(fn () => app(ClinicaService::class)->appendNote(
        $atencionObsoleta,
        $profesional,
        $profesional->user,
        ['contenido' => 'Nota en carrera'],
    ))->toThrow(ModelNotFoundException::class);

    expect($atencionObsoleta->notas()->count())->toBe(1);
    $this->assertDatabaseMissing('notas_clinicas', ['contenido' => 'Nota en carrera']);
});

it('rechaza con el error genérico el login de un usuario activo sin rol (H-5)', function (): void {
    $usuario = UserFactory::new()->create(['role_id' => null]);

    $this->post(route('login.store'), ['email' => $usuario->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);

    $this->assertGuest();
});

describe('limitador de inicio de sesión por IP (H-6)', function (): void {
    it('bloquea con 429 el intento 21 desde la misma IP aunque cada email sea distinto', function (): void {
        foreach (range(1, 20) as $intento) {
            fase2IntentoLogin($this, "intento{$intento}@patitasfelices.test", '10.0.0.1')
                ->assertRedirect(route('login'));
        }

        fase2IntentoLogin($this, 'intento21@patitasfelices.test', '10.0.0.1')
            ->assertTooManyRequests();
    });

    it('no bloquea a otra IP cuando una IP agotó su límite', function (): void {
        foreach (range(1, 21) as $intento) {
            fase2IntentoLogin($this, "intento{$intento}@patitasfelices.test", '10.0.0.1');
        }

        fase2IntentoLogin($this, 'intento1@patitasfelices.test', '10.0.0.2')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors(['email' => 'Las credenciales proporcionadas no son válidas.']);
    });
});

describe('contraseña de la cuenta del profesional (H-7)', function (): void {
    it('rechaza el alta de la cuenta sin crearla cuando la contraseña es inválida', function (array $contrasena, string $mensaje): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->from(route('portal.profesionales.create'))
            ->post(route('portal.profesionales.store'), [
                'nombre' => 'Laura',
                'estado' => 'activo',
                'usuario_email' => 'laura@patitasfelices.test',
                ...$contrasena,
            ])
            ->assertRedirect(route('portal.profesionales.create'))
            ->assertSessionHasErrors(['usuario_password' => $mensaje]);

        $this->assertDatabaseMissing('users', ['email' => 'laura@patitasfelices.test']);
        $this->assertDatabaseMissing('profesionales', ['nombre' => 'Laura']);
    })->with([
        'sin contraseña' => [[], 'Indica una contraseña para la cuenta del profesional.'],
        'con 11 caracteres' => [
            ['usuario_password' => 'Clave123456', 'usuario_password_confirmation' => 'Clave123456'],
            'La contraseña debe tener al menos 12 caracteres.',
        ],
        'con confirmación distinta' => [
            ['usuario_password' => 'ClaveSegura2026', 'usuario_password_confirmation' => 'ClaveSegura2027'],
            'Las contraseñas no coinciden.',
        ],
    ]);

    it('crea la cuenta con una contraseña de 12 caracteres confirmada', function (): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.profesionales.store'), [
                'nombre' => 'Laura',
                'estado' => 'activo',
                'usuario_email' => 'laura@patitasfelices.test',
                'usuario_password' => 'Clave1234567',
                'usuario_password_confirmation' => 'Clave1234567',
            ])
            ->assertSessionHasNoErrors();

        $usuario = User::query()->where('email', 'laura@patitasfelices.test')->firstOrFail();

        expect(Hash::check('Clave1234567', $usuario->password))->toBeTrue()
            ->and(Profesional::query()->where('nombre', 'Laura')->value('user_id'))->toBe($usuario->id);
    });

    it('conserva la contraseña actual al editar con el campo vacío', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $hashAnterior = $profesional->user->password;

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.profesionales.update', $profesional), [
                'nombre' => $profesional->nombre,
                'estado' => 'activo',
                'usuario_email' => $profesional->user->email,
                'usuario_password' => '',
                'usuario_password_confirmation' => '',
                'horarios' => fase2HorarioVacio(),
            ])
            ->assertRedirect(route('portal.profesionales.show', $profesional))
            ->assertSessionHasNoErrors();

        expect($profesional->user->fresh()->password)->toBe($hashAnterior);
    });

    it('cambia la contraseña al editar con una nueva de 12 caracteres confirmada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.profesionales.update', $profesional), [
                'nombre' => $profesional->nombre,
                'estado' => 'activo',
                'usuario_email' => $profesional->user->email,
                'usuario_password' => 'NuevaClave2026',
                'usuario_password_confirmation' => 'NuevaClave2026',
                'password_actual' => 'password',
                'horarios' => fase2HorarioVacio(),
            ])
            ->assertRedirect(route('portal.profesionales.show', $profesional))
            ->assertSessionHasNoErrors();

        expect(Hash::check('NuevaClave2026', $profesional->user->fresh()->password))->toBeTrue();
    });

    it('rechaza al editar una contraseña de 11 caracteres y conserva la actual', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $hashAnterior = $profesional->user->password;

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->from(route('portal.profesionales.edit', $profesional))
            ->put(route('portal.profesionales.update', $profesional), [
                'nombre' => $profesional->nombre,
                'estado' => 'activo',
                'usuario_email' => $profesional->user->email,
                'usuario_password' => 'Clave123456',
                'usuario_password_confirmation' => 'Clave123456',
                'horarios' => fase2HorarioVacio(),
            ])
            ->assertRedirect(route('portal.profesionales.edit', $profesional))
            ->assertSessionHasErrors(['usuario_password' => 'La contraseña debe tener al menos 12 caracteres.']);

        expect($profesional->user->fresh()->password)->toBe($hashAnterior);
    });
});

describe('historial compartido del expediente (H-9)', function (): void {
    beforeEach(function (): void {
        $this->mascota = MascotaFactory::new()->conPropietario()->create();
        $this->veterinarioA = ProfesionalFactory::new()->veterinario()->create([
            'nombre' => 'Ximena',
            'apellido' => 'Historialdeprueba',
        ]);
        $this->veterinarioB = ProfesionalFactory::new()->veterinario()->create();
        $this->atencionDeA = fase2AtencionSobre($this->mascota, $this->veterinarioA);
        $this->atencionDeB = fase2AtencionSobre($this->mascota, $this->veterinarioB);

        $notaInicial = $this->atencionDeA->notas()->firstOrFail();
        $this->notaVigenteDeA = NotaClinica::query()->create([
            'atencion_id' => $this->atencionDeA->id,
            'profesional_id' => $this->veterinarioA->id,
            'autor_id' => $this->veterinarioA->user_id,
            'contenido' => 'Nota corregida',
            'version' => 2,
            'nota_anterior_id' => $notaInicial->id,
        ]);
    });

    it('muestra la atención del otro veterinario con su profesional y solo la última versión de la nota', function (): void {
        $this->actingAs($this->veterinarioB->user)
            ->get(route('portal.atenciones.show', $this->atencionDeB))
            ->assertOk()
            ->assertSee('Atendió: Ximena Historialdeprueba')
            ->assertViewHas('historial', function (EloquentCollection $historial): bool {
                $atencion = $historial->sole();

                return $atencion->is($this->atencionDeA)
                    && $atencion->relationLoaded('profesional')
                    && $atencion->profesional->is($this->veterinarioA)
                    && $atencion->notas->pluck('id')->all() === [$this->notaVigenteDeA->id];
            });
    });

    it('indica «Sin profesional asignado» cuando la atención del historial no tiene profesional', function (): void {
        $this->atencionDeA->update(['profesional_id' => null]);

        $this->actingAs($this->veterinarioB->user)
            ->get(route('portal.atenciones.show', $this->atencionDeB))
            ->assertOk()
            ->assertSee('Atendió: Sin profesional asignado')
            ->assertDontSee('Atendió: Ximena Historialdeprueba');
    });

    it('sigue respondiendo 404 al abrir o anotar la atención del otro veterinario', function (): void {
        $this->actingAs($this->veterinarioB->user);

        $this->get(route('portal.atenciones.show', $this->atencionDeA))->assertNotFound();
        $this->post(route('portal.atenciones.notas.store', $this->atencionDeA), ['contenido' => 'Nota intrusa'])
            ->assertNotFound();

        expect($this->atencionDeA->notas()->count())->toBe(2);
        $this->assertDatabaseMissing('notas_clinicas', ['contenido' => 'Nota intrusa']);
    });
});
