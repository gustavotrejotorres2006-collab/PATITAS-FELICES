<?php

/**
 * Activación y desactivación de cuentas de cliente (rol Propietario) desde el
 * portal del personal (`portal.cuentas-cliente.estado`).
 *
 * - Solo el Administrador y el Superadministrador cambian el estado; el resto
 *   de roles recibe 403 y una cuenta del personal responde 404.
 * - Desactivar renueva el `remember_token`, elimina las sesiones guardadas de
 *   la cuenta (y solo las suyas) y deja de permitir el acceso a `/mi-cuenta`;
 *   reactivar lo devuelve.
 * - La auditoría guarda solo el estado; sin cambio de estado no se escribe nada.
 * - El control se muestra al Administrador en la ficha y en la pantalla de
 *   solicitudes de vinculación, nunca a la Recepcionista.
 */

use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\User;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Cuenta de cliente con una ficha vinculada (vinculación activa).
 *
 * @return array{0: User, 1: Propietario}
 */
function estadoCuentaClienteConFicha(): array
{
    $cuenta = UserFactory::new()->propietario()->create(['name' => 'Lucía Cliente']);
    $ficha = PropietarioFactory::new()->create(['user_id' => $cuenta->id]);
    VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $ficha->id,
        'user_id' => $cuenta->id,
        'solicitada_por' => $cuenta->id,
    ]);

    return [$cuenta, $ficha];
}

/**
 * Inserta una sesión guardada en la tabla de sesiones para la cuenta.
 */
function estadoCuentaClienteSesion(User $usuario, string $id): void
{
    DB::table(config('session.table'))->insert([
        'id' => $id,
        'user_id' => $usuario->id,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode(serialize([])),
        'last_activity' => now()->getTimestamp(),
    ]);
}

describe('desactivar y reactivar', function (): void {
    it('desactiva la cuenta, cierra sus sesiones y le niega el portal del cliente', function (Closure $crearActor): void {
        config(['session.driver' => 'database']);
        [$cuenta, $ficha] = estadoCuentaClienteConFicha();
        $actor = $crearActor();
        $tokenAnterior = $cuenta->remember_token;
        estadoCuentaClienteSesion($cuenta, 'sesion-cliente-1');
        estadoCuentaClienteSesion($cuenta, 'sesion-cliente-2');
        estadoCuentaClienteSesion($actor, 'sesion-actor');

        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertOk();

        $this->actingAs($actor)
            ->from(route('portal.propietarios.show', $ficha))
            ->patch(route('portal.cuentas-cliente.estado', $cuenta), ['estado' => 'inactivo'])
            ->assertRedirect(route('portal.propietarios.show', $ficha))
            ->assertSessionHas('success', 'Cuenta de cliente de '.$cuenta->name.' desactivada; se cerraron sus sesiones.');

        $cuenta->refresh();
        $auditoria = Auditoria::query()->where('accion', 'cuenta_cliente_desactivada')->sole();

        expect($cuenta->estado)->toBe('inactivo')
            ->and($cuenta->remember_token)->not->toBe($tokenAnterior)
            ->and(DB::table('sessions')->where('user_id', $cuenta->id)->count())->toBe(0)
            ->and(DB::table('sessions')->where('id', 'sesion-actor')->exists())->toBeTrue()
            ->and($auditoria->user_id)->toBe($actor->id)
            ->and($auditoria->entidad)->toBe('usuario')
            ->and($auditoria->entidad_id)->toBe($cuenta->id)
            ->and($auditoria->datos_anteriores)->toBe(['estado' => 'activo'])
            ->and($auditoria->datos_nuevos)->toBe(['estado' => 'inactivo'])
            ->and($ficha->fresh()->user_id)->toBe($cuenta->id);

        $this->actingAs($cuenta)->get(route('cliente.inicio'))->assertForbidden();
        $this->actingAs($cuenta)->get(route('cliente.mascotas.index'))->assertForbidden();
    })->with([
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
    ]);

    it('reactiva la cuenta y le devuelve el acceso a su portal', function (): void {
        [$cuenta] = estadoCuentaClienteConFicha();
        $cuenta->forceFill(['estado' => 'inactivo'])->save();
        $administrador = UserFactory::new()->administrador()->create();

        $this->actingAs($administrador)
            ->patch(route('portal.cuentas-cliente.estado', $cuenta), ['estado' => 'activo'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Cuenta de cliente de '.$cuenta->name.' reactivada.');

        $auditoria = Auditoria::query()->where('accion', 'cuenta_cliente_activada')->sole();

        expect($cuenta->fresh()->estado)->toBe('activo')
            ->and($auditoria->datos_anteriores)->toBe(['estado' => 'inactivo'])
            ->and($auditoria->datos_nuevos)->toBe(['estado' => 'activo']);

        $this->actingAs($cuenta->fresh())->get(route('cliente.inicio'))->assertOk();
    });

    it('no escribe nada si la cuenta ya tiene el estado pedido', function (string $estado): void {
        $cuenta = UserFactory::new()->propietario()->create(['estado' => $estado]);
        $tokenAnterior = $cuenta->remember_token;

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->patch(route('portal.cuentas-cliente.estado', $cuenta), ['estado' => $estado])
            ->assertSessionHasNoErrors();

        expect($cuenta->fresh())
            ->estado->toBe($estado)
            ->remember_token->toBe($tokenAnterior)
            ->and(Auditoria::query()->whereIn('accion', ['cuenta_cliente_desactivada', 'cuenta_cliente_activada'])->exists())->toBeFalse();
    })->with(['activo', 'inactivo']);

    it('valida el estado enviado', function (array $datos): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->patch(route('portal.cuentas-cliente.estado', $cuenta), $datos)
            ->assertSessionHasErrors('estado');

        expect($cuenta->fresh()->estado)->toBe('activo')
            ->and(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'sin estado' => [[]],
        'estado desconocido' => [['estado' => 'suspendido']],
    ]);
});

describe('permisos', function (): void {
    it('niega el cambio de estado a los roles que no son Administrador', function (Closure $crearActor): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->actingAs($crearActor())
            ->patch(route('portal.cuentas-cliente.estado', $cuenta), ['estado' => 'inactivo'])
            ->assertForbidden();

        expect($cuenta->fresh()->estado)->toBe('activo')
            ->and(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
        'Veterinario' => [fn (): User => UserFactory::new()->veterinario()->create()],
        'Propietario' => [fn (): User => UserFactory::new()->propietario()->create()],
        'Administrador inactivo' => [fn (): User => UserFactory::new()->administrador()->inactivo()->create()],
    ]);

    it('redirige al inicio de sesión a un visitante sin sesión', function (): void {
        $cuenta = UserFactory::new()->propietario()->create();

        $this->patch(route('portal.cuentas-cliente.estado', $cuenta), ['estado' => 'inactivo'])
            ->assertRedirect(route('login'));

        expect($cuenta->fresh()->estado)->toBe('activo');
    });

    it('responde 404 si la cuenta es del personal o no existe', function (Closure $crearObjetivo): void {
        $objetivo = $crearObjetivo();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->patch(route('portal.cuentas-cliente.estado', $objetivo?->id ?? 999999), ['estado' => 'inactivo'])
            ->assertNotFound();

        if ($objetivo !== null) {
            expect($objetivo->fresh()->estado)->toBe('activo');
        }

        expect(Auditoria::query()->exists())->toBeFalse();
    })->with([
        'Recepcionista' => [fn (): User => UserFactory::new()->recepcionista()->create()],
        'Veterinario' => [fn (): User => UserFactory::new()->veterinario()->create()],
        'Administrador' => [fn (): User => UserFactory::new()->administrador()->create()],
        'Superadministrador' => [fn (): User => UserFactory::new()->superadministrador()->create()],
        'inexistente' => [fn (): ?User => null],
    ]);
});

describe('visibilidad del control', function (): void {
    it('muestra al Administrador el control en la ficha vinculada según el estado de la cuenta', function (string $estado, string $boton, string $valorEnviado): void {
        [$cuenta, $ficha] = estadoCuentaClienteConFicha();
        $cuenta->forceFill(['estado' => $estado])->save();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.propietarios.show', $ficha))
            ->assertOk()
            ->assertSee(route('portal.cuentas-cliente.estado', $cuenta), false)
            ->assertSee($boton)
            ->assertSee('name="estado" value="'.$valorEnviado.'"', false);
    })->with([
        'cuenta activa' => ['activo', 'Desactivar cuenta de cliente', 'inactivo'],
        'cuenta inactiva' => ['inactivo', 'Reactivar cuenta de cliente', 'activo'],
    ]);

    it('no muestra el control a la Recepcionista', function (): void {
        [$cuenta, $ficha] = estadoCuentaClienteConFicha();

        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->get(route('portal.propietarios.show', $ficha))
            ->assertOk()
            ->assertDontSee(route('portal.cuentas-cliente.estado', $cuenta), false)
            ->assertDontSee('Desactivar cuenta de cliente');
    });

    it('muestra el control junto a la cuenta que solicita la vinculación', function (): void {
        $cuenta = UserFactory::new()->propietario()->create(['email' => 'solicita@example.com']);
        $ficha = PropietarioFactory::new()->create(['email' => 'solicita@example.com']);
        VinculacionPropietarioFactory::new()->create([
            'propietario_id' => $ficha->id,
            'user_id' => $cuenta->id,
            'solicitada_por' => $cuenta->id,
        ]);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.vinculaciones.solicitudes'))
            ->assertOk()
            ->assertSee(route('portal.cuentas-cliente.estado', $cuenta), false)
            ->assertSee('Desactivar cuenta de cliente');
    });
});
