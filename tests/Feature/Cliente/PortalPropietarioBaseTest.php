<?php

/**
 * Base del portal de propietarios (fase 1).
 *
 * - `RoleService::rolPropietario()` reutiliza el rol sin distinguir
 *   mayúsculas, lo crea activo si falta y rechaza uno desactivado.
 * - La migración del rol Propietario es idempotente, no altera un rol
 *   existente y `down()` solo lo elimina si ninguna cuenta lo usa.
 * - `/mi-cuenta`: solo Propietario activo con rol activo; el personal recibe
 *   403 y el invitado va al inicio de sesión. Un Propietario autenticado que
 *   abre `/login` vuelve a `cliente.inicio`.
 * - `google_id` oculto en la serialización y único; `google_id`, `avatar_url`
 *   y `origen` no asignables en masa (`origen` vale `clinica` por defecto).
 */

use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use App\Services\RoleService;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Instancia de la migración que garantiza el rol Propietario.
 */
function portalPropietarioMigracionRol(): object
{
    return require database_path('migrations/2026_12_09_023840_ensure_propietario_role_exists.php');
}

/**
 * Roles cuyo nombre es «propietario» sin distinguir mayúsculas.
 */
function portalPropietarioRoles(): Builder
{
    return Role::query()->whereRaw('LOWER(nombre) = ?', ['propietario']);
}

describe('RoleService::rolPropietario', function (): void {
    it('crea el rol Propietario activo cuando no existe', function (): void {
        portalPropietarioRoles()->delete();

        $rol = app(RoleService::class)->rolPropietario();

        expect($rol->nombre)->toBe('Propietario')
            ->and($rol->activo)->toBeTrue()
            ->and(portalPropietarioRoles()->count())->toBe(1);
    });

    it('reutiliza el rol existente sin distinguir mayúsculas', function (): void {
        $existente = portalPropietarioRoles()->firstOrFail();
        $existente->update(['nombre' => 'PROPIETARIO']);

        $rol = app(RoleService::class)->rolPropietario();

        expect($rol->id)->toBe($existente->id)
            ->and(portalPropietarioRoles()->count())->toBe(1);
    });

    it('rechaza el rol desactivado con un error en la clave rol', function (): void {
        portalPropietarioRoles()->update(['activo' => false]);

        expect(fn () => app(RoleService::class)->rolPropietario())
            ->toThrow(function (ValidationException $excepcion): void {
                expect($excepcion->errors())->toHaveKey('rol');
            });

        expect(portalPropietarioRoles()->count())->toBe(1);
    });
});

describe('migración del rol Propietario', function (): void {
    it('crea el rol activo una sola vez aunque se ejecute dos veces', function (): void {
        portalPropietarioRoles()->delete();
        $migracion = portalPropietarioMigracionRol();

        $migracion->up();
        $migracion->up();

        expect(portalPropietarioRoles()->count())->toBe(1)
            ->and(portalPropietarioRoles()->first())
            ->nombre->toBe('Propietario')
            ->activo->toBeTrue();
    });

    it('no modifica un rol existente con otras mayúsculas aunque esté desactivado', function (): void {
        portalPropietarioRoles()->delete();
        $existente = Role::query()->create([
            'nombre' => 'propietario',
            'descripcion' => 'Descripción previa',
            'activo' => false,
        ]);

        portalPropietarioMigracionRol()->up();

        expect(portalPropietarioRoles()->count())->toBe(1)
            ->and($existente->refresh())
            ->nombre->toBe('propietario')
            ->descripcion->toBe('Descripción previa')
            ->activo->toBeFalse();
    });

    it('elimina el rol al revertir solo si ninguna cuenta lo usa', function (bool $enUso): void {
        if ($enUso) {
            UserFactory::new()->propietario()->create();
        }

        portalPropietarioMigracionRol()->down();

        expect(portalPropietarioRoles()->exists())->toBe($enUso);
    })->with([
        'sin cuentas' => [false],
        'con una cuenta Propietario' => [true],
    ]);
});

describe('acceso a /mi-cuenta', function (): void {
    it('muestra el inicio al Propietario con su nombre y el botón de cerrar sesión', function (): void {
        $propietario = UserFactory::new()->propietario()->create(['name' => 'Lucía Ramírez']);

        $this->actingAs($propietario)
            ->get(route('cliente.inicio'))
            ->assertOk()
            ->assertSee('Hola, Lucía Ramírez')
            ->assertSee(route('logout'), false)
            ->assertSee('Cerrar sesión');
    });

    it('niega el acceso al personal', function (string $rol): void {
        $usuario = UserFactory::new()->{$rol}()->create();

        $this->actingAs($usuario)
            ->get(route('cliente.inicio'))
            ->assertForbidden();
    })->with(['superadministrador', 'administrador', 'recepcionista', 'veterinario']);

    it('niega el acceso del Propietario al portal del personal', function (): void {
        $propietario = UserFactory::new()->propietario()->create();

        $this->actingAs($propietario)
            ->get(route('portal.dashboard'))
            ->assertForbidden();
    });

    it('niega el acceso al Propietario con cuenta o rol desactivados', function (Closure $crearUsuario): void {
        $this->actingAs($crearUsuario())
            ->get(route('cliente.inicio'))
            ->assertForbidden();
    })->with([
        'cuenta inactiva' => [fn (): User => UserFactory::new()->propietario()->inactivo()->create()],
        'rol desactivado' => [function (): User {
            portalPropietarioRoles()->update(['activo' => false]);

            return UserFactory::new()->propietario()->create();
        }],
    ]);

    it('envía al invitado al inicio de sesión', function (): void {
        $this->get(route('cliente.inicio'))
            ->assertRedirect(route('login'));
    });

    it('devuelve al Propietario autenticado a su inicio cuando abre /login', function (): void {
        $this->actingAs(UserFactory::new()->propietario()->create())
            ->get(route('login'))
            ->assertRedirect(route('cliente.inicio'));
    });
});

describe('columnas de Google y origen', function (): void {
    it('oculta google_id al serializar al usuario', function (): void {
        $usuario = UserFactory::new()->propietario()->conGoogle()->create();

        expect($usuario->google_id)->not->toBeNull()
            ->and($usuario->toArray())->not->toHaveKey('google_id')
            ->and($usuario->toJson())->not->toContain($usuario->google_id);
    });

    it('ignora google_id y avatar_url en la asignación masiva del usuario', function (): void {
        $usuario = User::query()->create([
            'name' => 'Cliente Falso',
            'email' => 'cliente.falso@example.com',
            'password' => 'contraseña-segura-1',
            'google_id' => '123456789012345678901',
            'avatar_url' => 'https://example.com/avatar.png',
        ]);

        expect($usuario->refresh())
            ->google_id->toBeNull()
            ->avatar_url->toBeNull();
    });

    it('ignora origen en la asignación masiva y usa clinica por defecto', function (): void {
        $propietario = Propietario::query()->create([
            'codigo' => 'P-ORIGEN-1',
            'nombre' => 'Mario',
            'apellido' => 'Soto',
            'telefono' => '5512345678',
            'origen' => Propietario::ORIGEN_PORTAL,
        ]);

        expect($propietario->origen)->toBe(Propietario::ORIGEN_CLINICA)
            ->and($propietario->refresh()->origen)->toBe(Propietario::ORIGEN_CLINICA)
            ->and(PropietarioFactory::new()->desdePortal()->create()->refresh()->origen)
            ->toBe(Propietario::ORIGEN_PORTAL);
    });

    it('impide que dos cuentas compartan google_id pero admite varias sin él', function (): void {
        UserFactory::new()->count(2)->create();
        $existente = UserFactory::new()->propietario()->conGoogle()->create();

        expect(fn () => UserFactory::new()->propietario()->create(['google_id' => $existente->google_id]))
            ->toThrow(UniqueConstraintViolationException::class);

        expect(User::query()->whereNull('google_id')->count())->toBe(2);
    });
});
