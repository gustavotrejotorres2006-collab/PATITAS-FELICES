<?php

/**
 * Alergias de la mascota registradas desde el expediente (P-20).
 *
 * Solo el veterinario responsable registra o desactiva alergias, y solo en una
 * atención abierta (ajena → 404, cerrada → rechazo). Las alergias activas se
 * avisan al registrar y consultar la atención. La auditoría guarda nombres de
 * campos, nunca el texto clínico.
 */

use App\Models\Alergia;
use App\Models\Atencion;
use App\Models\Auditoria;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Atención abierta con nota y diagnóstico de un veterinario nuevo.
 */
function alergiasAtencion(?AtencionFactory $factory = null): Atencion
{
    return ($factory ?? AtencionFactory::new())->conNotaClinica()->conDiagnostico()->create();
}

/**
 * Alergia activa de la mascota de la atención.
 */
function alergiasRegistrada(Atencion $atencion, string $sustancia = 'Penicilina'): Alergia
{
    return $atencion->mascota->alergias()->create(['sustancia' => $sustancia, 'activa' => true]);
}

describe('registro de alergias', function (): void {
    it('registra la alergia con la atención y el usuario, y la audita sin texto clínico', function (): void {
        $atencion = alergiasAtencion();
        $veterinario = $atencion->profesional->user;

        $this->actingAs($veterinario)
            ->post(route('portal.atenciones.alergias.store', $atencion), [
                'sustancia' => '  Amoxicilina ',
                'reaccion' => 'Urticaria generalizada',
                'severidad' => 'grave',
                'observaciones' => '',
                'atencion_id' => 999,
                'registrada_por' => 999,
            ])
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasNoErrors();

        $alergia = Alergia::query()->sole();
        $auditoria = Auditoria::query()->where('accion', 'alergia_registrada')->sole();

        expect($alergia->only(['mascota_id', 'atencion_id', 'registrada_por', 'sustancia', 'severidad', 'activa']))->toBe([
            'mascota_id' => $atencion->mascota_id,
            'atencion_id' => $atencion->id,
            'registrada_por' => $veterinario->id,
            'sustancia' => 'Amoxicilina',
            'severidad' => 'grave',
            'activa' => true,
        ])
            ->and($auditoria->entidad_id)->toBe($alergia->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'folio_atencion' => $atencion->folio,
                'campos' => ['sustancia', 'reaccion', 'severidad'],
            ])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('Amoxicilina')
            ->not->toContain('Urticaria');
    });

    it('valida los campos en la bolsa de alergias', function (array $datos, string $campo): void {
        $atencion = alergiasAtencion();

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.store', $atencion), $datos)
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasErrorsIn('alergia', $campo);

        $this->assertDatabaseCount('alergias', 0);
    })->with([
        'sin sustancia' => [['sustancia' => '   '], 'sustancia'],
        'sustancia larga' => [['sustancia' => str_repeat('a', 256)], 'sustancia'],
        'severidad inválida' => [['sustancia' => 'Polen', 'severidad' => 'extrema'], 'severidad'],
        'reacción larga' => [['sustancia' => 'Polen', 'reaccion' => str_repeat('a', 2001)], 'reaccion'],
    ]);

    it('rechaza una segunda alergia activa a la misma sustancia', function (): void {
        $atencion = alergiasAtencion();
        alergiasRegistrada($atencion, 'Penicilina');

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.store', $atencion), ['sustancia' => 'PENICILINA'])
            ->assertSessionHasErrorsIn('alergia', 'sustancia');

        expect($atencion->mascota->alergias()->count())->toBe(1);
    });

    it('responde 404 en la atención de otro veterinario sin revelar errores de validación', function (): void {
        $atencion = alergiasAtencion();
        $otro = ProfesionalFactory::new()->veterinario()->create();

        $this->actingAs($otro->user)
            ->post(route('portal.atenciones.alergias.store', $atencion), ['sustancia' => ''])
            ->assertNotFound();

        $this->assertDatabaseCount('alergias', 0);
    });

    it('rechaza el registro en una atención cerrada', function (): void {
        $atencion = alergiasAtencion(AtencionFactory::new()->cerrada());

        $this->actingAs($atencion->profesional->user)
            ->from(route('portal.atenciones.show', $atencion))
            ->post(route('portal.atenciones.alergias.store', $atencion), ['sustancia' => 'Polen'])
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasErrorsIn('alergia', 'atencion');

        $this->assertDatabaseCount('alergias', 0);
        $this->assertDatabaseMissing('auditoria', ['accion' => 'alergia_registrada']);
    });

    it('prohíbe registrar o desactivar alergias a los roles no veterinarios', function (string $rol): void {
        $atencion = alergiasAtencion();
        $alergia = alergiasRegistrada($atencion);
        $this->actingAs(UserFactory::new()->{$rol}()->create());

        $this->post(route('portal.atenciones.alergias.store', $atencion), ['sustancia' => 'Polen'])->assertForbidden();
        $this->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]))->assertForbidden();

        expect($alergia->fresh()->activa)->toBeTrue()
            ->and($atencion->mascota->alergias()->count())->toBe(1);
    })->with(['administrador', 'recepcionista']);

    it('exige profesional activo al veterinario', function (): void {
        $atencion = alergiasAtencion();
        $atencion->profesional->update(['estado' => 'inactivo']);

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.store', $atencion), ['sustancia' => 'Polen'])
            ->assertForbidden();
    });
});

describe('desactivación de alergias', function (): void {
    it('desactiva la alergia, la conserva y la audita solo con el campo cambiado', function (): void {
        $atencion = alergiasAtencion();
        $alergia = alergiasRegistrada($atencion, 'Sulfas');

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]))
            ->assertRedirect(route('portal.atenciones.show', $atencion))
            ->assertSessionHasNoErrors();

        $auditoria = Auditoria::query()->where('accion', 'alergia_desactivada')->sole();

        expect($alergia->fresh()->activa)->toBeFalse()
            ->and($auditoria->entidad_id)->toBe($alergia->id)
            ->and($auditoria->datos_nuevos)->toBe(['folio_atencion' => $atencion->folio, 'campos' => ['activa']])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('Sulfas');
    });

    it('rechaza desactivar una alergia ya inactiva', function (): void {
        $atencion = alergiasAtencion();
        $alergia = alergiasRegistrada($atencion);
        $alergia->update(['activa' => false]);

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]))
            ->assertSessionHasErrorsIn('alergia', 'alergia');

        $this->assertDatabaseMissing('auditoria', ['accion' => 'alergia_desactivada']);
    });

    it('responde 404 con una atención ajena o una alergia de otra mascota', function (): void {
        $atencion = alergiasAtencion();
        $alergia = alergiasRegistrada($atencion);
        $otraMascota = MascotaFactory::new()->create();
        $alergiaAjena = $otraMascota->alergias()->create(['sustancia' => 'Látex', 'activa' => true]);
        $otro = ProfesionalFactory::new()->veterinario()->create();

        $this->actingAs($otro->user)
            ->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]))
            ->assertNotFound();
        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergiaAjena]))
            ->assertNotFound();

        expect($alergia->fresh()->activa)->toBeTrue()
            ->and($alergiaAjena->fresh()->activa)->toBeTrue();
    });

    it('rechaza desactivar desde una atención cerrada', function (): void {
        $atencion = alergiasAtencion(AtencionFactory::new()->cerrada());
        $alergia = alergiasRegistrada($atencion);

        $this->actingAs($atencion->profesional->user)
            ->post(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]))
            ->assertSessionHasErrorsIn('alergia', 'atencion');

        expect($alergia->fresh()->activa)->toBeTrue();
    });
});

describe('avisos de alergias', function (): void {
    it('avisa las alergias activas al registrar la atención de la cita', function (): void {
        $cita = CitaFactory::new()->enCurso()->create();
        $cita->mascota->alergias()->create(['sustancia' => 'Ivermectina', 'severidad' => 'grave', 'activa' => true]);
        $cita->mascota->alergias()->create(['sustancia' => 'Polen antiguo', 'activa' => false]);

        $this->actingAs($cita->profesional->user)
            ->get(route('portal.atenciones.create', $cita))
            ->assertOk()
            ->assertSeeInOrder(['role="alert"', 'Alergias activas', 'Ivermectina', '(grave)'], false)
            ->assertDontSee('Polen antiguo');
    });

    it('muestra en el expediente abierto el aviso, el formulario y la desactivación', function (): void {
        $atencion = alergiasAtencion();
        $alergia = alergiasRegistrada($atencion, '<script>alert(1)</script>');

        $this->actingAs($atencion->profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee(route('portal.atenciones.alergias.store', $atencion), false)
            ->assertSee(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]), false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    });

    it('no ofrece formulario ni desactivación en el expediente cerrado', function (): void {
        $atencion = alergiasAtencion(AtencionFactory::new()->cerrada());
        $alergia = alergiasRegistrada($atencion, 'Látex');

        $this->actingAs($atencion->profesional->user)
            ->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSee('Látex')
            ->assertSee('no admite cambios en las alergias')
            ->assertDontSee(route('portal.atenciones.alergias.store', $atencion), false)
            ->assertDontSee(route('portal.atenciones.alergias.desactivar', [$atencion, $alergia]), false);
    });
});
