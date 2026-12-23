<?php

/**
 * Listado, edición y activación/desactivación de proveedores (P-14).
 *
 * - Solo el Administrador accede.
 * - La auditoría guarda nombres de campos, nunca los datos de contacto.
 * - Un proveedor inactivo no aparece al recibir compras y se rechaza al recibirlas.
 */

use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\Proveedor;
use App\Models\User;
use App\Services\CompraService;
use App\Services\InventarioService;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Proveedor con los datos indicados (no existe factory).
 *
 * @param  array<string, mixed>  $atributos
 */
function proveedorGestionCrear(array $atributos = []): Proveedor
{
    return Proveedor::query()->create([
        'nombre' => 'Distribuidora Veterinaria',
        'telefono' => '5551234567',
        'email' => 'ventas@distribuidora.test',
        'direccion' => 'Calle 1',
        'estado' => 'activo',
        ...$atributos,
    ]);
}

function proveedorGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

it('rechaza a Recepcionista y Veterinario en las rutas de proveedores', function (string $rol, string $metodo, string $ruta): void {
    $proveedor = proveedorGestionCrear();

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->{$metodo}(
            route($ruta, $ruta === 'portal.inventario.proveedores.index' ? [] : $proveedor),
            $metodo === 'get' ? [] : ['nombre' => 'Cambiado', 'estado' => 'inactivo'],
        )
        ->assertForbidden();

    expect($proveedor->fresh()->only(['nombre', 'estado']))->toBe(['nombre' => 'Distribuidora Veterinaria', 'estado' => 'activo'])
        ->and(Auditoria::query()->count())->toBe(0);
})->with(['Recepcionista', 'Veterinario'])->with([
    'index' => ['get', 'portal.inventario.proveedores.index'],
    'edit' => ['get', 'portal.inventario.proveedores.edit'],
    'update' => ['put', 'portal.inventario.proveedores.update'],
    'estado' => ['patch', 'portal.inventario.proveedores.estado'],
]);

it('lista los proveedores activos e inactivos con su número de compras', function (): void {
    $activo = proveedorGestionCrear(['nombre' => 'Proveedor Alfa']);
    proveedorGestionCrear(['nombre' => 'Proveedor Beta', 'estado' => 'inactivo']);
    Compra::query()->create(['folio' => 'COMP-1', 'proveedor_id' => $activo->id, 'fecha' => '2026-11-01', 'estado' => 'recibida']);

    $this->actingAs(proveedorGestionAdministrador())
        ->get(route('portal.inventario.proveedores.index'))
        ->assertOk()
        ->assertSeeInOrder(['Proveedor Alfa', '1 compras · Activo', 'Proveedor Beta', '0 compras · Inactivo'])
        ->assertSee(route('portal.inventario.proveedores.edit', $activo), false);
});

it('abre la edición del proveedor', function (): void {
    $proveedor = proveedorGestionCrear();

    $this->actingAs(proveedorGestionAdministrador())
        ->get(route('portal.inventario.proveedores.edit', $proveedor))
        ->assertOk()
        ->assertSee('ventas@distribuidora.test')
        ->assertSee('data-confirmacion', false);
});

it('actualiza el proveedor y audita solo los nombres de los campos', function (): void {
    $administrador = proveedorGestionAdministrador();
    $proveedor = proveedorGestionCrear();

    $this->actingAs($administrador)
        ->put(route('portal.inventario.proveedores.update', $proveedor), [
            'nombre' => 'Distribuidora Veterinaria',
            'telefono' => '5559876543',
            'email' => 'compras@nuevo.test',
            'direccion' => 'Calle 1',
        ])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('portal.inventario.proveedores.index'));

    $auditoria = Auditoria::query()->where('accion', 'proveedor_actualizado')->sole();

    expect($proveedor->fresh()->only(['telefono', 'email']))->toBe(['telefono' => '5559876543', 'email' => 'compras@nuevo.test'])
        ->and($auditoria->entidad)->toBe('proveedor')
        ->and($auditoria->entidad_id)->toBe($proveedor->id)
        ->and($auditoria->user_id)->toBe($administrador->id)
        ->and($auditoria->datos_anteriores)->toBeNull()
        ->and($auditoria->datos_nuevos)->toBe(['campos' => ['telefono', 'email']])
        ->and(json_encode([$auditoria->datos_anteriores, $auditoria->datos_nuevos]))
        ->not->toContain('5559876543')
        ->not->toContain('compras@nuevo.test')
        ->not->toContain('5551234567');
});

it('valida los datos del proveedor', function (array $datos, string $campo): void {
    $proveedor = proveedorGestionCrear();

    $this->actingAs(proveedorGestionAdministrador())
        ->put(route('portal.inventario.proveedores.update', $proveedor), [
            'nombre' => 'Distribuidora Veterinaria',
            ...$datos,
        ])
        ->assertSessionHasErrors($campo);

    expect($proveedor->fresh()->email)->toBe('ventas@distribuidora.test');
})->with([
    'nombre vacío' => [['nombre' => ''], 'nombre'],
    'correo no válido' => [['email' => 'no-es-correo'], 'email'],
    'teléfono demasiado largo' => [['telefono' => str_repeat('1', 51)], 'telefono'],
]);

it('desactiva el proveedor, lo audita y lo quita del selector de compras', function (): void {
    $administrador = proveedorGestionAdministrador();
    $proveedor = proveedorGestionCrear(['nombre' => 'Proveedor Retirado']);

    $this->actingAs($administrador)
        ->patch(route('portal.inventario.proveedores.estado', $proveedor), ['estado' => 'inactivo'])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('success');

    $auditoria = Auditoria::query()->where('accion', 'proveedor_estado_cambiado')->sole();

    expect($proveedor->fresh()->estado)->toBe('inactivo')
        ->and($auditoria->only(['entidad', 'entidad_id', 'user_id', 'datos_anteriores', 'datos_nuevos']))->toBe([
            'entidad' => 'proveedor',
            'entidad_id' => $proveedor->id,
            'user_id' => $administrador->id,
            'datos_anteriores' => ['estado' => 'activo'],
            'datos_nuevos' => ['estado' => 'inactivo'],
        ]);

    proveedorGestionCrear(['nombre' => 'Proveedor Vigente']);
    ProductoFactory::new()->create();

    // Sin el aviso «Proveedor Proveedor Retirado desactivado», que nombra al proveedor.
    session()->forget('success');

    $this->actingAs($administrador)
        ->get(route('portal.inventario.compras.create'))
        ->assertOk()
        ->assertSee('Proveedor Vigente')
        ->assertDontSee('Proveedor Retirado');
});

it('rechaza recibir una compra de un proveedor inactivo', function (): void {
    $proveedor = proveedorGestionCrear(['estado' => 'inactivo']);
    $producto = ProductoFactory::new()->create();

    $this->actingAs(proveedorGestionAdministrador())
        ->post(route('portal.inventario.compras.store'), [
            'proveedor_id' => $proveedor->id,
            'fecha' => now()->toDateString(),
            'detalles' => [['producto_id' => $producto->id, 'cantidad' => '5', 'costo_unitario' => '10']],
        ])
        ->assertSessionHasErrors('proveedor_id');

    expect(Compra::query()->count())->toBe(0);
});

it('rechaza en el servicio la compra de un proveedor desactivado', function (): void {
    $usuario = proveedorGestionAdministrador();
    $proveedor = proveedorGestionCrear();
    $producto = ProductoFactory::new()->create();
    app(CompraService::class)->cambiarEstadoProveedor($proveedor, 'inactivo', $usuario->id, null, null);

    expect(fn () => app(InventarioService::class)->receivePurchase(
        ['proveedor_id' => $proveedor->id, 'fecha' => now()->toDateString()],
        [['producto_id' => $producto->id, 'cantidad' => 1, 'costo_unitario' => 1]],
        $usuario,
    ))->toThrow(ValidationException::class, CompraService::MENSAJE_PROVEEDOR_INACTIVO);

    expect(Compra::query()->count())->toBe(0)
        ->and($producto->lotes()->count())->toBe(0);
});
