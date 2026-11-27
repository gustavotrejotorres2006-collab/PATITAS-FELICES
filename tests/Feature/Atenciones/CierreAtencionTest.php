<?php

/**
 * Cierre de atenciones desde el expediente (`portal.atenciones.cerrar`).
 *
 * Regla provisional (ver `ClinicaService::closeAttention()`): solo el veterinario
 * responsable con profesional activo cierra su atención, y no puede hacerlo con
 * una hospitalización internada ni con una cirugía programada. El cierre es
 * irreversible desde el portal y deja el expediente en solo lectura.
 */

use App\Models\Atencion;
use App\Models\Auditoria;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\Profesional;
use App\Services\ClinicaService;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea una atención abierta con nota clínica v1 del profesional indicado.
 */
function cierreAtencionDe(Profesional $profesional, ?AtencionFactory $factory = null): Atencion
{
    $cita = CitaFactory::new()->completada()->create(['profesional_id' => $profesional->id]);

    return ($factory ?? AtencionFactory::new())->conNotaClinica()->create(['cita_id' => $cita->id]);
}

/**
 * Interna la atención en una cama ocupada desde hace cinco horas.
 */
function cierreInternar(Atencion $atencion): Hospitalizacion
{
    return Hospitalizacion::query()->create([
        'folio' => 'HOS-CIERRE-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHours(5),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
}

/**
 * Programa una cirugía de la atención para mañana.
 */
function cierreProgramarCirugia(Atencion $atencion): Cirugia
{
    return Cirugia::query()->create([
        'folio' => 'CIR-CIERRE-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => now()->addDay(),
        'duracion_minutos' => 60,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now()->subDay(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

describe('cierre por el veterinario responsable', function (): void {
    it('cierra la atención, guarda quién y cuándo, y lo audita', function (): void {
        $this->freezeTime();
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $atencion->refresh();
        expect($atencion->estado)->toBe('cerrada')
            ->and($atencion->cerrada_at->toDateTimeString())->toBe(now()->toDateTimeString())
            ->and($atencion->cerrada_por)->toBe($profesional->user_id);

        $auditoria = Auditoria::query()->where('accion', 'atencion_cerrada')->sole();
        expect($auditoria->entidad)->toBe('atencion')
            ->and($auditoria->entidad_id)->toBe($atencion->id)
            ->and($auditoria->user_id)->toBe($profesional->user_id)
            ->and($auditoria->datos_nuevos)->toBe(['folio' => $atencion->folio]);
    });

    it('muestra en el expediente cerrado la fecha y el usuario que lo cerró, sin el botón de cierre', function (): void {
        $this->freezeTime();
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);
        $this->actingAs($profesional->user)->post(route('portal.atenciones.cerrar', $atencion));

        $this->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee('Cerrada el '.now()->format('d/m/Y H:i').' por '.$profesional->user->name.'.')
            ->assertDontSee(route('portal.atenciones.cerrar', $atencion))
            ->assertSee('Esta atención está cerrada y no admite nuevas notas.');
    });

    it('ofrece el botón de cierre con confirmación en una atención abierta sin pendientes', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee(route('portal.atenciones.cerrar', $atencion))
            ->assertSee('data-confirmacion', false);
    });

    it('rechaza un segundo cierre sin cambiar los datos del primero', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->cerrada());
        $cerradaAt = $atencion->cerrada_at->toDateTimeString();

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertSessionHasErrors(['atencion' => 'La atención ya está cerrada.']);

        expect($atencion->fresh()->cerrada_at->toDateTimeString())->toBe($cerradaAt);
        $this->assertDatabaseMissing('auditoria', ['accion' => 'atencion_cerrada']);
    });
});

describe('acceso', function (): void {
    it('responde 404 al cerrar la atención de otro veterinario sin cerrarla', function (): void {
        $atencionAjena = cierreAtencionDe(ProfesionalFactory::new()->veterinario()->create());

        $this->actingAs(ProfesionalFactory::new()->veterinario()->create()->user)
            ->post(route('portal.atenciones.cerrar', $atencionAjena))
            ->assertNotFound();

        expect($atencionAjena->fresh()->estado)->toBe('abierta')
            ->and($atencionAjena->fresh()->cerrada_at)->toBeNull();
    });

    it('rechaza con 403 al veterinario con profesional inactivo sin cerrar su atención', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);
        $profesional->update(['estado' => 'inactivo']);

        $this->actingAs($profesional->user()->firstOrFail())
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertForbidden();

        expect($atencion->fresh()->estado)->toBe('abierta');
    });

    it('responde 404 desde el servicio cuando el profesional no es el responsable', function (): void {
        $atencion = cierreAtencionDe(ProfesionalFactory::new()->veterinario()->create());
        $otro = ProfesionalFactory::new()->veterinario()->create();

        expect(fn () => app(ClinicaService::class)->closeAttention($atencion, $otro, $otro->user))
            ->toThrow(ModelNotFoundException::class);
        expect($atencion->fresh()->estado)->toBe('abierta');
    });
});

describe('procedimientos pendientes', function (): void {
    it('rechaza el cierre con una hospitalización internada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        cierreInternar($atencion);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertSessionHasErrors(['atencion' => 'Da de alta la hospitalización antes de cerrar la atención.']);

        expect($atencion->fresh()->estado)->toBe('abierta');
    });

    it('rechaza el cierre con una cirugía programada', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);
        cierreProgramarCirugia($atencion);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertSessionHasErrors(['atencion' => 'Completa o cancela la cirugía programada antes de cerrar la atención.']);

        expect($atencion->fresh()->estado)->toBe('abierta');
    });

    it('deshabilita el botón y explica el motivo cuando hay un procedimiento pendiente', function (string $motivo, Closure $pendiente): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $pendiente($atencion);

        $this->actingAs($profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee($motivo)
            ->assertDontSee(route('portal.atenciones.cerrar', $atencion));
    })->with([
        'hospitalización internada' => ['Da de alta la hospitalización antes de cerrar la atención.', fn (Atencion $atencion) => cierreInternar($atencion)],
        'cirugía programada' => ['Completa o cancela la cirugía programada antes de cerrar la atención.', fn (Atencion $atencion) => cierreProgramarCirugia($atencion)],
    ]);

    it('permite el cierre cuando la hospitalización ya tiene alta', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        cierreInternar($atencion)->update(['estado' => 'alta', 'alta_at' => now(), 'dada_por' => $profesional->user_id]);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertSessionHasNoErrors();

        expect($atencion->fresh()->estado)->toBe('cerrada');
    });

    it('permite el cierre cuando la cirugía ya se completó', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);
        cierreProgramarCirugia($atencion)->update(['estado' => 'completada']);

        $this->actingAs($profesional->user)
            ->post(route('portal.atenciones.cerrar', $atencion))
            ->assertSessionHasNoErrors();

        expect($atencion->fresh()->estado)->toBe('cerrada');
    });

    it('revalida contra la base de datos y rechaza una instancia obsoleta internada tras leerla', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $obsoleta = Atencion::query()->findOrFail($atencion->id);
        cierreInternar($atencion);

        expect(fn () => app(ClinicaService::class)->closeAttention($obsoleta, $profesional, $profesional->user))
            ->toThrow(ValidationException::class, 'Da de alta la hospitalización antes de cerrar la atención.');
        expect($atencion->fresh()->estado)->toBe('abierta');
        $this->assertDatabaseMissing('auditoria', ['accion' => 'atencion_cerrada']);
    });
});

describe('expediente cerrado en solo lectura', function (): void {
    it('rechaza una nota posterior al cierre', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional);
        $this->actingAs($profesional->user)->post(route('portal.atenciones.cerrar', $atencion));

        $this->post(route('portal.atenciones.notas.store', $atencion), ['contenido' => 'Nota tras el cierre'])
            ->assertNotFound();

        expect($atencion->notas()->count())->toBe(1);
    });

    it('rechaza un monitoreo posterior al cierre sin registrarlo', function (): void {
        $this->freezeTime();
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $this->actingAs($profesional->user)->post(route('portal.atenciones.cerrar', $atencion));
        $hospitalizacion = cierreInternar($atencion);

        $this->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), [
            'temperatura_c' => 38.5,
            'tratamiento' => 'Fluidoterapia.',
            'nota_progreso' => 'Monitoreo tras el cierre.',
        ])->assertSessionHasErrors(['hospitalizacion' => 'La atención está cerrada y no admite nuevas notas de monitoreo.']);

        expect($hospitalizacion->monitoreos()->count())->toBe(0)
            ->and($atencion->notas()->count())->toBe(1);
    });

    it('retira la atención cerrada de los selectores del tablero hospitalario', function (): void {
        $profesional = ProfesionalFactory::new()->veterinario()->create();
        $atencion = cierreAtencionDe($profesional, AtencionFactory::new()->hospitalizacionRecomendada());
        $this->actingAs($profesional->user);

        $this->get(route('portal.hospitalizaciones.index'))
            ->assertViewHas('admissionAttentions', fn (Collection $atenciones): bool => $atenciones->pluck('id')->all() === [$atencion->id])
            ->assertViewHas('surgeryAttentions', fn (Collection $atenciones): bool => $atenciones->pluck('id')->all() === [$atencion->id]);

        $this->post(route('portal.atenciones.cerrar', $atencion));

        $this->get(route('portal.hospitalizaciones.index'))
            ->assertViewHas('admissionAttentions', fn (Collection $atenciones): bool => $atenciones->isEmpty())
            ->assertViewHas('surgeryAttentions', fn (Collection $atenciones): bool => $atenciones->isEmpty());
    });
});
