<?php

/**
 * Edición y activación/desactivación de productos de inventario (P-14).
 *
 * - Solo el Administrador accede a editar, cambiar estado y ver el kardex.
 * - El código es único al editar (ignora el propio producto).
 * - Con lotes registrados no se cambian unidad base, lote ni caducidad.
 * - Un producto inactivo no aparece en los selectores y no se compra ni consume.
 * - La auditoría guarda nombres de campos, nunca sus valores.
 */

use App\Models\Auditoria;
use App\Models\Compra;
use App\Models\Producto;
use App\Models\User;
use App\Services\InventarioService;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Datos válidos del formulario de edición a partir del producto actual.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function productoGestionDatos(Producto $producto, array $cambios = []): array
{
    return [
        'categoria_id' => $producto->categoria_id,
        'codigo' => $producto->codigo,
        'codigo_barras' => $producto->codigo_barras,
        'nombre' => $producto->nombre,
        'descripcion' => $producto->descripcion,
        'unidad_base' => $producto->unidad_base,
        'costo_referencia' => (string) $producto->costo_referencia,
        'precio_venta' => (string) $producto->precio_venta,
        'stock_minimo' => (string) $producto->stock_minimo,
        'stock_optimo' => $producto->stock_optimo,
        'venta_publico' => $producto->venta_publico ? '1' : '0',
        'uso_interno' => $producto->uso_interno ? '1' : '0',
        'maneja_lote' => $producto->maneja_lote ? '1' : '0',
        'maneja_caducidad' => $producto->maneja_caducidad ? '1' : '0',
        'publicado_tienda' => $producto->publicado_tienda ? '1' : '0',
        'descripcion_tienda' => $producto->descripcion_tienda,
        ...$cambios,
    ];
}

function productoGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

describe('autorización', function (): void {
    it('rechaza a Recepcionista y Veterinario en las rutas de productos', function (string $rol, string $metodo, string $ruta): void {
        $producto = ProductoFactory::new()->create(['nombre' => 'Original']);

        $this->actingAs(UserFactory::new()->conRol($rol)->create())
            ->{$metodo}(route($ruta, $producto), $metodo === 'get' ? [] : productoGestionDatos($producto, ['nombre' => 'Cambiado', 'estado' => 'inactivo']))
            ->assertForbidden();

        expect($producto->fresh()->only(['nombre', 'estado']))->toBe(['nombre' => 'Original', 'estado' => 'activo'])
            ->and(Auditoria::query()->count())->toBe(0);
    })->with(['Recepcionista', 'Veterinario'])->with([
        'edit' => ['get', 'portal.inventario.productos.edit'],
        'update' => ['put', 'portal.inventario.productos.update'],
        'estado' => ['patch', 'portal.inventario.productos.estado'],
        'kardex' => ['get', 'portal.inventario.productos.kardex'],
    ]);

    it('permite al Administrador abrir la edición del producto', function (): void {
        $producto = ProductoFactory::new()->create(['nombre' => 'Jeringa 3 ml']);

        $this->actingAs(productoGestionAdministrador())
            ->get(route('portal.inventario.productos.edit', $producto))
            ->assertOk()
            ->assertSee('Jeringa 3 ml')
            ->assertSee(route('portal.inventario.productos.estado', $producto), false)
            ->assertSee('data-confirmacion', false);
    });

    it('enlaza la edición, el kardex y los proveedores desde el panel de inventario', function (): void {
        $producto = ProductoFactory::new()->create();

        $this->actingAs(productoGestionAdministrador())
            ->get(route('portal.inventario.index'))
            ->assertOk()
            ->assertSee(route('portal.inventario.productos.edit', $producto), false)
            ->assertSee(route('portal.inventario.productos.kardex', $producto), false)
            ->assertSee(route('portal.inventario.proveedores.index'), false);
    });
});

describe('edición', function (): void {
    it('actualiza el producto y audita solo los nombres de los campos cambiados', function (): void {
        $administrador = productoGestionAdministrador();
        $producto = ProductoFactory::new()->create(['nombre' => 'Gasas', 'precio_venta' => '80.00']);

        $this->actingAs($administrador)
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'nombre' => 'Gasas estériles',
                'precio_venta' => '123.45',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.inventario.index'))
            ->assertSessionHas('success');

        $auditoria = Auditoria::query()->where('accion', 'producto_actualizado')->sole();

        expect($producto->fresh()->only(['nombre', 'precio_venta']))->toBe(['nombre' => 'Gasas estériles', 'precio_venta' => '123.45'])
            ->and($auditoria->entidad)->toBe('producto')
            ->and($auditoria->entidad_id)->toBe($producto->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->datos_anteriores)->toBeNull()
            ->and($auditoria->datos_nuevos)->toBe(['campos' => ['nombre', 'precio_venta']])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('123.45')
            ->not->toContain('estériles');
    });

    it('no audita una edición sin cambios', function (): void {
        $producto = ProductoFactory::new()->create();

        $this->actingAs(productoGestionAdministrador())
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto))
            ->assertSessionHasNoErrors();

        expect(Auditoria::query()->count())->toBe(0);
    });

    it('rechaza un código usado por otro producto pero acepta conservar el propio', function (): void {
        ProductoFactory::new()->create(['codigo' => 'OCUPADO', 'codigo_barras' => '750000000001']);
        $producto = ProductoFactory::new()->create(['codigo' => 'PROPIO', 'codigo_barras' => '750000000002']);
        $administrador = productoGestionAdministrador();

        $this->actingAs($administrador)
            ->from(route('portal.inventario.productos.edit', $producto))
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'codigo' => 'OCUPADO',
                'codigo_barras' => '750000000001',
            ]))
            ->assertRedirect(route('portal.inventario.productos.edit', $producto))
            ->assertSessionHasErrors(['codigo', 'codigo_barras']);

        expect($producto->fresh()->codigo)->toBe('PROPIO');

        $this->actingAs($administrador)
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, ['nombre' => 'Nuevo nombre']))
            ->assertSessionHasNoErrors();

        expect($producto->fresh()->only(['codigo', 'nombre']))->toBe(['codigo' => 'PROPIO', 'nombre' => 'Nuevo nombre']);
    });

    it('rechaza cambiar la unidad o el control por lote y caducidad si el producto tiene lotes', function (string $campo, mixed $valor): void {
        $producto = ProductoFactory::new()->conStock(5)->create(['unidad_base' => 'pieza']);

        $this->actingAs(productoGestionAdministrador())
            ->from(route('portal.inventario.productos.edit', $producto))
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                $campo => $valor,
                'nombre' => 'No debe guardarse',
            ]))
            ->assertRedirect(route('portal.inventario.productos.edit', $producto))
            ->assertSessionHasErrors([$campo => InventarioService::MENSAJE_CAMPO_BLOQUEADO]);

        $actual = $producto->fresh();

        expect($actual->only(['unidad_base', 'maneja_lote', 'maneja_caducidad', 'nombre']))->toBe([
            'unidad_base' => 'pieza',
            'maneja_lote' => false,
            'maneja_caducidad' => false,
            'nombre' => $producto->nombre,
        ])->and(Auditoria::query()->count())->toBe(0);
    })->with([
        'unidad base' => ['unidad_base', 'caja'],
        'maneja lote' => ['maneja_lote', '1'],
        'maneja caducidad' => ['maneja_caducidad', '1'],
    ]);

    it('bloquea esos campos también con lotes agotados', function (): void {
        $producto = ProductoFactory::new()->create(['unidad_base' => 'pieza']);
        LoteInventarioFactory::new()->agotado()->create(['producto_id' => $producto->id]);

        $this->actingAs(productoGestionAdministrador())
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, ['unidad_base' => 'caja']))
            ->assertSessionHasErrors('unidad_base');

        expect($producto->fresh()->unidad_base)->toBe('pieza');
    });

    it('permite cambiar la unidad y el control por lote y caducidad si no hay lotes', function (): void {
        $producto = ProductoFactory::new()->create(['unidad_base' => 'pieza']);

        $this->actingAs(productoGestionAdministrador())
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'unidad_base' => 'caja',
                'maneja_lote' => '1',
                'maneja_caducidad' => '1',
            ]))
            ->assertSessionHasNoErrors();

        expect($producto->fresh()->only(['unidad_base', 'maneja_lote', 'maneja_caducidad']))->toBe([
            'unidad_base' => 'caja',
            'maneja_lote' => true,
            'maneja_caducidad' => true,
        ]);
    });

    it('exige la capacidad óptima al editar un producto vinculado a una vacuna', function (): void {
        $producto = ProductoFactory::new()->vacuna(10)->create();

        $this->actingAs(productoGestionAdministrador())
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, ['stock_optimo' => '']))
            ->assertSessionHasErrors('stock_optimo');

        expect((float) $producto->fresh()->stock_optimo)->toBe(10.0);
    });

    it('solo permite publicar productos vendibles al público y con descripción', function (): void {
        $producto = ProductoFactory::new()->create([
            'venta_publico' => false,
            'uso_interno' => true,
        ]);
        $datos = productoGestionDatos($producto, [
            'publicado_tienda' => '1',
            'descripcion_tienda' => 'Producto de prueba.',
        ]);

        $this->actingAs(productoGestionAdministrador())
            ->from(route('portal.inventario.productos.edit', $producto))
            ->put(route('portal.inventario.productos.update', $producto), $datos)
            ->assertRedirect(route('portal.inventario.productos.edit', $producto))
            ->assertSessionHasErrors('publicado_tienda');

        expect($producto->fresh()->publicado_tienda)->toBeFalse();

        $producto->update(['venta_publico' => true, 'uso_interno' => false]);

        $this->actingAs(productoGestionAdministrador())
            ->from(route('portal.inventario.productos.edit', $producto))
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'publicado_tienda' => '1',
                'descripcion_tienda' => '',
            ]))
            ->assertRedirect(route('portal.inventario.productos.edit', $producto))
            ->assertSessionHasErrors('descripcion_tienda');

        expect($producto->fresh()->publicado_tienda)->toBeFalse();
    });

    it('guarda una fotografía nueva en el disco público y elimina la anterior', function (): void {
        Storage::fake('public');
        $administrador = productoGestionAdministrador();
        $producto = ProductoFactory::new()->create(['foto_path' => 'productos/anterior.jpg']);
        Storage::disk('public')->put('productos/anterior.jpg', 'imagen anterior');

        $this->actingAs($administrador)
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'foto' => UploadedFile::fake()->image('producto.png', 100, 100),
            ]))
            ->assertSessionHasNoErrors();

        $rutaNueva = $producto->fresh()->foto_path;

        expect($rutaNueva)->toStartWith('productos/')
            ->and($rutaNueva)->not->toBe('productos/anterior.jpg');
        Storage::disk('public')->assertExists($rutaNueva);
        Storage::disk('public')->assertMissing('productos/anterior.jpg');
    });

    it('borra la fotografía nueva y conserva la anterior si la actualización falla', function (): void {
        Storage::fake('public');
        $administrador = productoGestionAdministrador();
        $producto = ProductoFactory::new()->create(['foto_path' => 'productos/anterior.jpg']);
        Storage::disk('public')->put('productos/anterior.jpg', 'imagen anterior');
        $this->mock(InventarioService::class)
            ->shouldReceive('actualizarProducto')
            ->once()
            ->andThrow(new RuntimeException('Falla simulada al actualizar.'));

        $this->actingAs($administrador)
            ->put(route('portal.inventario.productos.update', $producto), productoGestionDatos($producto, [
                'foto' => UploadedFile::fake()->image('producto.png', 100, 100),
            ]))
            ->assertServerError();

        expect(Storage::disk('public')->allFiles('productos'))->toBe(['productos/anterior.jpg'])
            ->and($producto->fresh()->foto_path)->toBe('productos/anterior.jpg');
    });
});

describe('estado', function (): void {
    it('desactiva y reactiva el producto auditando el cambio de estado', function (): void {
        $administrador = productoGestionAdministrador();
        $producto = ProductoFactory::new()->create();

        $this->actingAs($administrador)
            ->patch(route('portal.inventario.productos.estado', $producto), ['estado' => 'inactivo'])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        expect($producto->fresh()->estado)->toBe('inactivo');

        $this->actingAs($administrador)
            ->patch(route('portal.inventario.productos.estado', $producto), ['estado' => 'activo'])
            ->assertSessionHasNoErrors();

        $auditorias = Auditoria::query()->where('accion', 'producto_estado_cambiado')->orderBy('id')->get();

        expect($producto->fresh()->estado)->toBe('activo')
            ->and($auditorias)->toHaveCount(2)
            ->and($auditorias->map->only(['entidad', 'entidad_id', 'user_id', 'datos_anteriores', 'datos_nuevos'])->all())->toBe([
                ['entidad' => 'producto', 'entidad_id' => $producto->id, 'user_id' => $administrador->id, 'datos_anteriores' => ['estado' => 'activo'], 'datos_nuevos' => ['estado' => 'inactivo']],
                ['entidad' => 'producto', 'entidad_id' => $producto->id, 'user_id' => $administrador->id, 'datos_anteriores' => ['estado' => 'inactivo'], 'datos_nuevos' => ['estado' => 'activo']],
            ]);
    });

    it('no audita si el estado no cambia y valida el estado recibido', function (): void {
        $administrador = productoGestionAdministrador();
        $producto = ProductoFactory::new()->create();

        $this->actingAs($administrador)
            ->patch(route('portal.inventario.productos.estado', $producto), ['estado' => 'activo'])
            ->assertSessionHasNoErrors();

        $this->actingAs($administrador)
            ->patch(route('portal.inventario.productos.estado', $producto), ['estado' => 'eliminado'])
            ->assertSessionHasErrors('estado');

        expect($producto->fresh()->estado)->toBe('activo')
            ->and(Auditoria::query()->count())->toBe(0);
    });

    it('excluye el producto inactivo de los selectores de compra y consumo', function (): void {
        ProductoFactory::new()->inactivo()->create(['codigo' => 'INACT-01', 'nombre' => 'Producto retirado']);

        $administrador = productoGestionAdministrador();

        $this->actingAs($administrador)
            ->get(route('portal.inventario.index'))
            ->assertOk()
            ->assertSee('Producto retirado')
            ->assertDontSee('INACT-01 · Producto retirado');

        ProductoFactory::new()->create(['nombre' => 'Producto vigente']);

        $this->actingAs($administrador)
            ->get(route('portal.inventario.compras.create'))
            ->assertOk()
            ->assertSee('Producto vigente')
            ->assertDontSee('Producto retirado');
    });

    it('rechaza recibir una compra de un producto inactivo', function (): void {
        $producto = ProductoFactory::new()->inactivo()->create();

        $this->actingAs(productoGestionAdministrador())
            ->post(route('portal.inventario.compras.store'), [
                'fecha' => now()->toDateString(),
                'detalles' => [['producto_id' => $producto->id, 'cantidad' => '5', 'costo_unitario' => '10']],
            ])
            ->assertSessionHasErrors('detalles.0.producto_id');

        expect($producto->lotes()->count())->toBe(0);
    });

    it('rechaza registrar una salida de un producto inactivo', function (): void {
        $producto = ProductoFactory::new()->conStock(5)->inactivo()->create();

        $this->actingAs(productoGestionAdministrador())
            ->post(route('portal.inventario.consumos.store'), [
                'producto_id' => $producto->id,
                'cantidad' => '1',
                'motivo' => 'Prueba',
            ])
            ->assertSessionHasErrors('producto_id');

        expect((float) $producto->lotes()->sum('cantidad_disponible'))->toBe(5.0);
    });

    it('rechaza en el servicio la compra y el consumo de un producto desactivado', function (): void {
        $usuario = productoGestionAdministrador();
        $producto = ProductoFactory::new()->conStock(5)->create();
        $servicio = app(InventarioService::class);
        $servicio->cambiarEstadoProducto($producto, 'inactivo', $usuario->id, null, null);

        expect(fn () => $servicio->consume($producto, 1, $usuario, 'Salida'))
            ->toThrow(ModelNotFoundException::class)
            ->and(fn () => $servicio->receivePurchase(
                ['fecha' => now()->toDateString()],
                [['producto_id' => $producto->id, 'cantidad' => 1, 'costo_unitario' => 1]],
                $usuario,
            ))->toThrow(ModelNotFoundException::class);

        expect((float) $producto->lotes()->sum('cantidad_disponible'))->toBe(5.0)
            ->and($producto->lotes()->count())->toBe(1)
            ->and(Compra::query()->count())->toBe(0);
    });
});
