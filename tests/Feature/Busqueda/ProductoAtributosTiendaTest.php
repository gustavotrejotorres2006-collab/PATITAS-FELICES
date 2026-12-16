<?php

/**
 * Atributos de tienda del producto: marca, contenido, etapa de vida, tamaño de
 * mascota y especies de destino, en el alta y en la edición.
 */

use App\Models\CategoriaProducto;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Producto;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->admin = UserFactory::new()->administrador()->create();
    $this->perro = Especie::query()->create(['clave' => 'perro', 'nombre' => 'Perro', 'orden' => 1, 'activo' => true]);
    $this->gato = Especie::query()->create(['clave' => 'gato', 'nombre' => 'Gato', 'orden' => 2, 'activo' => true]);
    $this->marca = Marca::query()->create(['nombre' => 'Huellitas', 'activo' => true]);
});

function datosProductoTienda(array $cambios = []): array
{
    return [
        'codigo' => 'PRD-'.fake()->unique()->numerify('#####'),
        'nombre' => 'Croqueta premium',
        'unidad_base' => 'pieza',
        'costo_referencia' => '50',
        'precio_venta' => '80',
        'stock_minimo' => '1',
        'venta_publico' => '1',
        'uso_interno' => '0',
        'maneja_lote' => '0',
        'maneja_caducidad' => '0',
        ...$cambios,
    ];
}

function datosEdicionTienda(Producto $producto, array $cambios = []): array
{
    return datosProductoTienda([
        'codigo' => $producto->codigo,
        'nombre' => $producto->nombre,
        'unidad_base' => $producto->unidad_base,
        'maneja_lote' => $producto->maneja_lote ? '1' : '0',
        'maneja_caducidad' => $producto->maneja_caducidad ? '1' : '0',
        ...$cambios,
    ]);
}

it('el alta guarda marca, contenido, etapa, tamaño y especies', function (): void {
    $this->actingAs($this->admin)
        ->post(route('portal.inventario.productos.store'), datosProductoTienda([
            'marca_id' => $this->marca->id,
            'contenido' => ' 4 kg ',
            'etapa_vida' => 'cachorro',
            'tamano_mascota' => 'grande',
            'especies' => [$this->perro->id, $this->gato->id],
        ]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $producto = Producto::query()->where('nombre', 'Croqueta premium')->firstOrFail();

    expect($producto->only(['marca_id', 'contenido', 'etapa_vida', 'tamano_mascota']))->toBe([
        'marca_id' => $this->marca->id, 'contenido' => '4 kg', 'etapa_vida' => 'cachorro', 'tamano_mascota' => 'grande',
    ])->and($producto->especies()->pluck('especies.id')->sort()->values()->all())->toBe([$this->perro->id, $this->gato->id]);
});

it('una edición sin los campos nuevos conserva lo que ya tenía el producto', function (): void {
    $producto = ProductoFactory::new()->create(['marca_id' => $this->marca->id, 'etapa_vida' => 'adulto', 'contenido' => '1 kg']);
    $producto->especies()->attach($this->perro);

    $this->actingAs($this->admin)
        ->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['nombre' => 'Renombrado']))
        ->assertSessionHasNoErrors();

    $producto->refresh();

    expect($producto->nombre)->toBe('Renombrado')
        ->and($producto->only(['marca_id', 'etapa_vida', 'contenido']))->toBe(['marca_id' => $this->marca->id, 'etapa_vida' => 'adulto', 'contenido' => '1 kg'])
        ->and($producto->especies()->count())->toBe(1);
});

it('la edición cambia las especies y un especies[] vacío las quita todas', function (): void {
    $producto = ProductoFactory::new()->create();
    $producto->especies()->attach($this->perro);

    $this->actingAs($this->admin)
        ->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['especies' => ['', $this->gato->id]]))
        ->assertSessionHasNoErrors();

    expect($producto->especies()->pluck('especies.id')->all())->toBe([$this->gato->id]);

    $this->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['especies' => ['']]))
        ->assertSessionHasNoErrors();

    expect($producto->especies()->count())->toBe(0);
});

it('rechaza valores fuera de catálogo', function (array $cambios, string $campo): void {
    $this->actingAs($this->admin)
        ->post(route('portal.inventario.productos.store'), datosProductoTienda($cambios))
        ->assertSessionHasErrors($campo);
})->with([
    'marca inexistente' => [['marca_id' => 9999], 'marca_id'],
    'etapa desconocida' => [['etapa_vida' => 'anciano'], 'etapa_vida'],
    'tamaño desconocido' => [['tamano_mascota' => 'gigante'], 'tamano_mascota'],
    'especie inexistente' => [['especies' => [9999]], 'especies.0'],
]);

it('rechaza una marca inactiva salvo que sea la actual del producto', function (): void {
    $inactiva = Marca::query()->create(['nombre' => 'Antigua', 'activo' => false]);
    $producto = ProductoFactory::new()->create(['marca_id' => $inactiva->id]);

    $this->actingAs($this->admin)
        ->post(route('portal.inventario.productos.store'), datosProductoTienda(['marca_id' => $inactiva->id]))
        ->assertSessionHasErrors('marca_id');

    $this->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['marca_id' => $inactiva->id]))
        ->assertSessionHasNoErrors();
});

it('el formulario de edición recibe el árbol de categorías, marcas, especies y las seleccionadas', function (): void {
    $producto = ProductoFactory::new()->create();
    $producto->especies()->attach($this->gato);

    $respuesta = $this->actingAs($this->admin)->get(route('portal.inventario.productos.edit', $producto))->assertOk();

    expect($respuesta->viewData('marcasProducto'))->toBe([$this->marca->id => 'Huellitas'])
        ->and($respuesta->viewData('especiesProducto'))->toBe([$this->perro->id => 'Perro', $this->gato->id => 'Gato'])
        ->and($respuesta->viewData('especiesSeleccionadas'))->toBe([$this->gato->id])
        ->and($respuesta->viewData('etapasVida'))->toHaveKey('cachorro')
        ->and($respuesta->viewData('categoriasJerarquia'))->toBeInstanceOf(Collection::class);
});

it('con solo la categoría raíz elegida guarda la raíz; la subcategoría elegida tiene prioridad', function (): void {
    $alimento = CategoriaProducto::query()->create(['nombre' => 'Alimento', 'activo' => true]);
    $seco = CategoriaProducto::query()->create(['nombre' => 'Seco', 'parent_id' => $alimento->id, 'activo' => true]);
    $juguetes = CategoriaProducto::query()->create(['nombre' => 'Juguetes', 'activo' => true]);

    $this->actingAs($this->admin)
        ->post(route('portal.inventario.productos.store'), datosProductoTienda(['nombre' => 'Solo raíz', 'categoria_raiz_id' => $alimento->id, 'categoria_id' => '']))
        ->assertSessionHasNoErrors();
    $this->post(route('portal.inventario.productos.store'), datosProductoTienda(['nombre' => 'Con sub', 'categoria_raiz_id' => $alimento->id, 'categoria_id' => $seco->id]))
        ->assertSessionHasNoErrors();

    $producto = Producto::query()->where('nombre', 'Con sub')->firstOrFail();

    expect(Producto::query()->where('nombre', 'Solo raíz')->value('categoria_id'))->toBe($alimento->id)
        ->and($producto->categoria_id)->toBe($seco->id);

    $this->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['categoria_raiz_id' => $juguetes->id, 'categoria_id' => '']))
        ->assertSessionHasNoErrors();

    expect($producto->fresh()->categoria_id)->toBe($juguetes->id);

    $this->put(route('portal.inventario.productos.update', $producto), datosEdicionTienda($producto, ['categoria_raiz_id' => 9999, 'categoria_id' => '']))
        ->assertSessionHasErrors('categoria_id');
});
