<?php

/**
 * Validación por el personal de las mascotas registradas por el cliente desde
 * su portal (`portal.mascotas.validar`).
 *
 * - Valida el Administrador, el Superadministrador o la Recepcionista; el
 *   resto de roles recibe 403.
 * - Solo se validan mascotas de origen `portal` sin validar: una de la clínica
 *   o una ya validada no cambia y no deja auditoría.
 * - Una mascota fusionada responde 404.
 * - El aviso y la insignia «Pendiente de validar» solo aparecen en mascotas
 *   del portal sin validar.
 *
 * El origen `portal` del alta y el tope de mascotas sin validar se prueban en
 * `Cliente/PortalClienteTest`.
 */

use App\Models\Auditoria;
use App\Models\Mascota;
use App\Models\User;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

const VALIDACION_MASCOTA_AVISO = 'Registrada por el cliente; pendiente de validar';

describe('validar', function (): void {
    it('marca como validada una mascota del portal y lo audita', function (Closure $crearActor): void {
        $this->freezeSecond();
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();
        $actor = $crearActor();

        $this->actingAs($actor)
            ->patch(route('portal.mascotas.validar', $mascota))
            ->assertRedirect(route('portal.mascotas.show', $mascota))
            ->assertSessionHas('success', 'Mascota '.$mascota->nombre.' validada.');

        $mascota->refresh();
        $auditoria = Auditoria::query()->where('accion', 'mascota_validada')->sole();

        expect($mascota->validado_por)->toBe($actor->id)
            ->and($mascota->validado_at->equalTo(now()))->toBeTrue()
            ->and($mascota->origen)->toBe(Mascota::ORIGEN_PORTAL)
            ->and($mascota->estaPendienteDeValidar())->toBeFalse()
            ->and($auditoria->user_id)->toBe($actor->id)
            ->and($auditoria->entidad)->toBe('mascota')
            ->and($auditoria->entidad_id)->toBe($mascota->id)
            ->and($auditoria->datos_anteriores)->toBeNull()
            ->and($auditoria->datos_nuevos)->toBe(['validado_por' => $actor->id]);
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
    ]);

    it('no cambia una mascota registrada por la clínica', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->patch(route('portal.mascotas.validar', $mascota))
            ->assertRedirect(route('portal.mascotas.show', $mascota))
            ->assertSessionHas('success', 'La mascota la registró la clínica; no requiere validación.');

        expect($mascota->fresh())
            ->origen->toBe(Mascota::ORIGEN_CLINICA)
            ->validado_por->toBeNull()
            ->validado_at->toBeNull()
            ->and(Auditoria::query()->where('accion', 'mascota_validada')->exists())->toBeFalse();
    });

    it('no vuelve a validar una mascota ya validada', function (): void {
        $primera = UserFactory::new()->recepcionista()->create();
        $segunda = UserFactory::new()->administrador()->create();
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();

        $this->actingAs($primera)->patch(route('portal.mascotas.validar', $mascota))->assertSessionHasNoErrors();
        $validadaAt = $mascota->fresh()->validado_at;

        $this->travel(5)->minutes();

        $this->actingAs($segunda)
            ->patch(route('portal.mascotas.validar', $mascota))
            ->assertRedirect(route('portal.mascotas.show', $mascota))
            ->assertSessionHas('success', 'La mascota ya estaba validada.');

        expect($mascota->fresh())
            ->validado_por->toBe($primera->id)
            ->and($mascota->fresh()->validado_at->equalTo($validadaAt))->toBeTrue()
            ->and(Auditoria::query()->where('accion', 'mascota_validada')->count())->toBe(1);
    });

    it('responde 404 a una mascota fusionada o inexistente', function (Closure $crearMascotaId): void {
        $mascotaId = $crearMascotaId();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->patch(route('portal.mascotas.validar', $mascotaId))
            ->assertNotFound();

        expect(Auditoria::query()->where('accion', 'mascota_validada')->exists())->toBeFalse();
    })->with([
        'fusionada' => [function (): int {
            $destino = MascotaFactory::new()->conPropietario()->create();
            $fusionada = MascotaFactory::new()->desdePortal()->fusionadaEn($destino)->create();

            return $fusionada->id;
        }],
        'inexistente' => [fn (): int => 999999],
    ]);

    it('niega la validación a los roles sin permiso', function (Closure $crearActor): void {
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();

        $this->actingAs($crearActor())
            ->patch(route('portal.mascotas.validar', $mascota))
            ->assertForbidden();

        expect($mascota->fresh()->estaPendienteDeValidar())->toBeTrue()
            ->and(Auditoria::query()->where('accion', 'mascota_validada')->exists())->toBeFalse();
    })->with([
        'Veterinario' => [fn (): User => UserFactory::new()->veterinario()->create()],
        'Propietario' => [fn (): User => UserFactory::new()->propietario()->create()],
        'Recepcionista inactiva' => [fn (): User => UserFactory::new()->recepcionista()->inactivo()->create()],
    ]);

    it('redirige al inicio de sesión a un visitante sin sesión', function (): void {
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();

        $this->patch(route('portal.mascotas.validar', $mascota))->assertRedirect(route('login'));

        expect($mascota->fresh()->estaPendienteDeValidar())->toBeTrue();
    });
});

describe('aviso de mascota pendiente', function (): void {
    it('muestra el aviso y el botón en la ficha de una mascota del portal sin validar', function (Closure $crearActor): void {
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();

        $this->actingAs($crearActor())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee(VALIDACION_MASCOTA_AVISO)
            ->assertSee(route('portal.mascotas.validar', $mascota), false)
            ->assertSee('Marcar como validada');
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
    ]);

    it('muestra quién validó la mascota y oculta el aviso', function (): void {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(10, 30));
        $recepcionista = UserFactory::new()->recepcionista()->create(['name' => 'Paola Recepción']);
        $mascota = MascotaFactory::new()->desdePortal()->conPropietario()->create();
        $this->actingAs($recepcionista)->patch(route('portal.mascotas.validar', $mascota))->assertSessionHasNoErrors();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertSee('Validada por Paola Recepción el 09/12/2026 10:30')
            ->assertDontSee(VALIDACION_MASCOTA_AVISO)
            ->assertDontSee('Marcar como validada');
    });

    it('no muestra el aviso en una mascota de la clínica', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.mascotas.show', $mascota))
            ->assertOk()
            ->assertDontSee(VALIDACION_MASCOTA_AVISO)
            ->assertDontSee(route('portal.mascotas.validar', $mascota), false);
    });

    it('marca con la insignia solo las mascotas del portal sin validar en la ficha del propietario', function (): void {
        $ficha = PropietarioFactory::new()->create();
        MascotaFactory::new()->desdePortal()->conPropietario($ficha)->create(['nombre' => 'Pendiente']);

        $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.propietarios.show', $ficha))
            ->assertOk()
            ->assertSee('Pendiente de validar');

        expect(substr_count($respuesta->getContent(), 'Pendiente de validar'))->toBe(1);

        $fichaClinica = PropietarioFactory::new()->create();
        MascotaFactory::new()->conPropietario($fichaClinica)->create();
        MascotaFactory::new()->desdePortal()->conPropietario($fichaClinica)->create([
            'validado_por' => UserFactory::new()->recepcionista()->create()->id,
            'validado_at' => now(),
        ]);

        $this->get(route('portal.propietarios.show', $fichaClinica))
            ->assertOk()
            ->assertDontSee('Pendiente de validar');
    });
});
