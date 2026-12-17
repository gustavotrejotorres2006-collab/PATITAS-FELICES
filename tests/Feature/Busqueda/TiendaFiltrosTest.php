<?php

use App\Models\CategoriaProducto;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->cuenta = UserFactory::new()->propietario()->create();
    $this->alimento = CategoriaProducto::query()->create(['nombre' => 'Alimento', 'activo' => true]);
    $this->juguetes = CategoriaProducto::query()->create(['nombre' => 'Juguetes', 'activo' => true]);
});

function publicado(array $atributos = [], float $stock = 5): Producto
{
    return ProductoFactory::new()->conStock($stock)->create(['publicado_tienda' => true, ...$atributos]);
}

function nombresTienda($test, array $parametros = []): array
{
    return collect($test->actingAs($test->cuenta)->get(route('cliente.tienda.index', $parametros))->assertOk()->viewData('productos')->items())
        ->pluck('nombre')
        ->all();
}

it('busca sin acentos y nunca muestra productos ocultos aunque coincidan', function (): void {
    publicado(['nombre' => 'Croquetas Salmón']);
    ProductoFactory::new()->conStock(5)->create(['nombre' => 'Croquetas ocultas', 'publicado_tienda' => false]);
    ProductoFactory::new()->conStock(5)->create(['nombre' => 'Croquetas internas', 'publicado_tienda' => true, 'uso_interno' => true]);

    expect(nombresTienda($this, ['buscar' => 'croquetas salmon']))->toBe(['Croquetas Salmón'])
        ->and(nombresTienda($this, ['buscar' => 'croquetas']))->toBe(['Croquetas Salmón']);
});

it('filtra por categoría raíz (con sus subcategorías) o subcategoría y da el árbol con conteos', function (): void {
    $seco = CategoriaProducto::query()->create(['nombre' => 'Alimento seco', 'parent_id' => $this->alimento->id, 'activo' => true]);
    $humedo = CategoriaProducto::query()->create(['nombre' => 'Alimento húmedo', 'parent_id' => $this->alimento->id, 'activo' => true]);
    publicado(['nombre' => 'Croqueta', 'categoria_id' => $seco->id]);
    publicado(['nombre' => 'Lata', 'categoria_id' => $humedo->id]);
    publicado(['nombre' => 'Pelota', 'categoria_id' => $this->juguetes->id]);
    ProductoFactory::new()->create(['nombre' => 'Oculto', 'categoria_id' => $seco->id, 'publicado_tienda' => false]);

    expect(nombresTienda($this, ['categoria' => $this->alimento->slug]))->toBe(['Croqueta', 'Lata'])
        ->and(nombresTienda($this, ['categoria' => $seco->slug]))->toBe(['Croqueta']);

    $respuesta = $this->actingAs($this->cuenta)->get(route('cliente.tienda.index', ['categoria' => $this->juguetes->slug]));
    $arbol = $respuesta->viewData('categorias')->keyBy('slug');

    expect(collect($respuesta->viewData('productos')->items())->pluck('nombre')->all())->toBe(['Pelota'])
        ->and($arbol[$this->alimento->slug]->total)->toBe(2)
        ->and($arbol[$this->alimento->slug]->subcategorias->pluck('total', 'slug')->all())->toEqualCanonicalizing([$seco->slug => 1, $humedo->slug => 1])
        ->and($arbol[$this->juguetes->slug]->total)->toBe(1)
        ->and(collect($respuesta->viewData('conteoCategorias'))->pluck('total', 'slug')->all())->toEqualCanonicalizing([
            $this->alimento->slug => 2, $seco->slug => 1, $humedo->slug => 1, $this->juguetes->slug => 1,
        ])
        ->and(collect($respuesta->viewData('chips'))->firstWhere('campo', 'categoria')['valor'])->toBe('Juguetes');

    $this->actingAs($this->cuenta)->get(route('cliente.tienda.index', ['categoria' => 'no-existe']))->assertSessionHasErrors('categoria');
});

it('filtra por especie, marca, etapa y tamaño; etapa y tamaño incluyen «todas»', function (): void {
    $perro = Especie::query()->create(['clave' => 'perro', 'nombre' => 'Perro', 'orden' => 1, 'activo' => true]);
    $gato = Especie::query()->create(['clave' => 'gato', 'nombre' => 'Gato', 'orden' => 2, 'activo' => true]);
    $marca = Marca::query()->create(['nombre' => 'Huellitas Pro', 'activo' => true]);

    publicado(['nombre' => 'Croqueta cachorro', 'marca_id' => $marca->id, 'etapa_vida' => 'cachorro', 'tamano_mascota' => 'grande'])->especies()->attach($perro);
    publicado(['nombre' => 'Arena', 'etapa_vida' => 'todas', 'tamano_mascota' => 'todas'])->especies()->attach($gato);
    publicado(['nombre' => 'Plato', 'etapa_vida' => 'adulto', 'tamano_mascota' => 'mini'])->especies()->attach([$perro->id, $gato->id]);

    expect(nombresTienda($this, ['especie' => 'perro']))->toBe(['Croqueta cachorro', 'Plato'])
        ->and(nombresTienda($this, ['marca' => $marca->slug]))->toBe(['Croqueta cachorro'])
        ->and(nombresTienda($this, ['etapa' => 'cachorro']))->toBe(['Arena', 'Croqueta cachorro'])
        ->and(nombresTienda($this, ['tamano' => 'mini']))->toBe(['Arena', 'Plato'])
        ->and(nombresTienda($this, ['especie' => 'gato', 'etapa' => 'adulto']))->toBe(['Arena', 'Plato']);

    $respuesta = $this->actingAs($this->cuenta)->get(route('cliente.tienda.index', ['especie' => 'perro', 'marca' => $marca->slug]));

    expect($respuesta->viewData('especies'))->toBe(['perro' => 'Perro', 'gato' => 'Gato'])
        ->and($respuesta->viewData('marcas'))->toBe([$marca->slug => 'Huellitas Pro'])
        ->and($respuesta->viewData('etapas'))->toHaveKey('senior')
        ->and(collect($respuesta->viewData('chips'))->pluck('valor', 'campo')->all())->toMatchArray(['especie' => 'Perro', 'marca' => 'Huellitas Pro'])
        ->and($respuesta->viewData('productos')->first()->relationLoaded('marca'))->toBeTrue();

    $this->actingAs($this->cuenta)->get(route('cliente.tienda.index', ['etapa' => 'anciano']))->assertSessionHasErrors('etapa');
});

it('filtra por rango de precio y ordena por precio y novedad', function (): void {
    publicado(['nombre' => 'Barato', 'precio_venta' => '50.00', 'created_at' => now()->subDays(3)]);
    publicado(['nombre' => 'Medio', 'precio_venta' => '150.00', 'created_at' => now()->subDays(2)]);
    publicado(['nombre' => 'Caro', 'precio_venta' => '900.00', 'created_at' => now()->subDay()]);

    expect(nombresTienda($this, ['precio_min' => 100, 'precio_max' => 500]))->toBe(['Medio'])
        ->and(nombresTienda($this, ['orden' => 'precio_desc']))->toBe(['Caro', 'Medio', 'Barato'])
        ->and(nombresTienda($this, ['orden' => 'precio_asc']))->toBe(['Barato', 'Medio', 'Caro'])
        ->and(nombresTienda($this, ['orden' => 'novedad']))->toBe(['Caro', 'Medio', 'Barato']);

    $this->actingAs($this->cuenta)
        ->get(route('cliente.tienda.index', ['precio_min' => 500, 'precio_max' => 100]))
        ->assertSessionHasErrors('precio_max');
});

it('solo disponibles descuenta las reservas vigentes de otros pedidos', function (): void {
    publicado(['nombre' => 'Agotado'], 0);
    $reservado = publicado(['nombre' => 'Reservado'], 2);
    publicado(['nombre' => 'Libre'], 2);
    $pedido = PedidoFactory::new()->create(['estado' => Pedido::ESTADO_PENDIENTE_PAGO, 'reservado_hasta' => now()->addMinutes(20)]);
    PedidoDetalle::query()->create(['pedido_id' => $pedido->id, 'producto_id' => $reservado->id, 'cantidad' => 2, 'precio_unitario' => '80.00', 'total' => '160.00']);

    expect(nombresTienda($this, ['disponible' => 1]))->toBe(['Libre'])
        ->and(nombresTienda($this))->toEqualCanonicalizing(['Agotado', 'Reservado', 'Libre']);

    $pedido->update(['reservado_hasta' => now()->subMinute()]);

    expect(nombresTienda($this, ['disponible' => 1]))->toEqualCanonicalizing(['Reservado', 'Libre']);
});

it('la relevancia pone primero los nombres que empiezan por el término', function (): void {
    publicado(['nombre' => 'Arnés para perro']);
    publicado(['nombre' => 'Perro de peluche']);

    expect(nombresTienda($this, ['buscar' => 'perro']))->toBe(['Perro de peluche', 'Arnés para perro']);
});

it('filtra solo por precio máximo, también con el mínimo vacío que envía el formulario', function (): void {
    publicado(['nombre' => 'Barato', 'precio_venta' => '50.00']);
    publicado(['nombre' => 'Caro', 'precio_venta' => '900.00']);

    expect(nombresTienda($this, ['precio_max' => 100]))->toBe(['Barato'])
        ->and(nombresTienda($this, ['precio_min' => '', 'precio_max' => 100]))->toBe(['Barato']);
});
