<?php

/**
 * NavegacionService: los enlaces del sidebar, la barra inferior y el panel
 * «Menú» solo llevan a secciones que el rol puede abrir según los middleware
 * `role:` de routes/web.php, y la barra móvil tiene como máximo cuatro accesos.
 */

use App\Models\Role;
use App\Models\User;
use App\Services\NavegacionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class);

/**
 * Usuario en memoria con su rol precargado (sin base de datos).
 */
function navegacionUsuario(string $rol): User
{
    $usuario = User::factory()->make();
    $usuario->setRelation('role', new Role(['nombre' => $rol]));

    return $usuario;
}

/**
 * Roles que admite el middleware `role:` de una ruta con nombre.
 *
 * @return list<string>
 */
function navegacionRolesDeRuta(string $nombre): array
{
    $middleware = collect(Route::getRoutes()->getByName($nombre)->gatherMiddleware())
        ->first(fn (string $m): bool => Str::startsWith($m, 'role:'));

    return explode(',', Str::after((string) $middleware, 'role:'));
}

it('solo enlaza secciones permitidas y limita la barra móvil a cuatro accesos', function (string $rol, int $principales): void {
    $servicio = new NavegacionService(Request::create('/'));
    $enlaces = $servicio->enlacesPersonal(navegacionUsuario($rol));

    expect($enlaces)->not->toBeEmpty()
        ->and($servicio->principales($enlaces))->toHaveCount($principales);

    foreach ($enlaces as $enlace) {
        expect(navegacionRolesDeRuta($enlace['route']))->toContain($rol);
    }
})->with([
    'Administrador' => ['Administrador', 4],
    'Recepcionista' => ['Recepcionista', 4],
    'Veterinario' => ['Veterinario', 3],
]);

it('da al Superadministrador los mismos accesos que al Administrador', function (): void {
    $servicio = new NavegacionService(Request::create('/'));

    expect($servicio->enlacesPersonal(navegacionUsuario('Superadministrador')))
        ->toBe($servicio->enlacesPersonal(navegacionUsuario('Administrador')));
});

it('no da enlaces sin cuenta ni a un rol desconocido', function (): void {
    $servicio = new NavegacionService(Request::create('/'));

    expect($servicio->enlacesPersonal(null))->toBe([])
        ->and($servicio->enlacesPersonal(navegacionUsuario('Auditor')))->toBe([]);
});

it('marca el botón «Menú» cuando la sección actual no está en la barra', function (string $ruta, bool $enMenu): void {
    $peticion = Request::create('/');
    $peticion->setRouteResolver(fn () => Route::getRoutes()->getByName($ruta));
    $servicio = new NavegacionService($peticion);

    expect($servicio->seccionActivaEnMenu($servicio->enlacesPersonal(navegacionUsuario('Administrador'))))->toBe($enMenu);
})->with([
    'Inventario, solo en el menú' => ['portal.inventario.index', true],
    'Agenda, en la barra' => ['portal.citas.index', false],
]);

it('agrupa la navegación del personal por categorías según el rol', function (string $rol, array $grupos): void {
    $servicio = new NavegacionService(Request::create('/'));
    $navegacion = $servicio->navegacionPersonal(navegacionUsuario($rol));

    $claves = array_column(array_filter($navegacion, fn (array $entrada): bool => $entrada['tipo'] === 'grupo'), 'clave');

    expect(array_values($claves))->toBe($grupos)
        ->and($servicio->aplanar($navegacion))->toBe($servicio->enlacesPersonal(navegacionUsuario($rol)));
})->with([
    'Administrador' => ['Administrador', ['agenda', 'pacientes', 'ventas', 'inventario', 'administracion']],
    'Recepcionista' => ['Recepcionista', ['agenda', 'pacientes', 'ventas']],
    'Veterinario, sin grupos' => ['Veterinario', []],
]);

it('marca solo la sección más concreta de la página actual y abre su grupo', function (string $ruta, string $activa, string $grupo): void {
    $peticion = Request::create('/');
    $peticion->setRouteResolver(fn () => Route::getRoutes()->getByName($ruta));
    $servicio = new NavegacionService($peticion);
    $navegacion = $servicio->navegacionPersonal(navegacionUsuario('Administrador'));

    $activas = array_filter($servicio->aplanar($navegacion), fn (array $enlace): bool => $enlace['active']);
    $gruposAbiertos = array_filter($navegacion, fn (array $entrada): bool => $entrada['tipo'] === 'grupo' && $entrada['active']);

    expect(array_column($activas, 'route'))->toBe([$activa])
        ->and(array_column($gruposAbiertos, 'clave'))->toBe([$grupo]);
})->with([
    'Agendar cita gana a Agenda' => ['portal.citas.create', 'portal.citas.create', 'agenda'],
    'Agenda' => ['portal.citas.index', 'portal.citas.index', 'agenda'],
    'Registrar entrada gana a Compras e Inventario' => ['portal.inventario.compras.create', 'portal.inventario.compras.create', 'inventario'],
    'Compras gana a Inventario' => ['portal.inventario.compras.index', 'portal.inventario.compras.index', 'inventario'],
    'Mascotas de un propietario' => ['portal.propietarios.mascotas.create', 'portal.mascotas.index', 'pacientes'],
    'Cobrar una venta' => ['portal.ventas.create', 'portal.ventas.create', 'ventas'],
]);
