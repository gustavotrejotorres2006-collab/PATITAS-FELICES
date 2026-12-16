<?php

use App\Models\CategoriaProducto;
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

it('filtra por categoría y da conteos por categoría sin aplicar el filtro de categoría', function (): void {
    publicado(['nombre' => 'Croqueta', 'categoria_id' => $this->alimento->id]);
    publicado(['nombre' => 'Lata', 'categoria_id' => $this->alimento->id]);
    publicado(['nombre' => 'Pelota', 'categoria_id' => $this->juguetes->id]);
    ProductoFactory::new()->create(['nombre' => 'Oculto', 'categoria_id' => $this->juguetes->id, 'publicado_tienda' => false]);

    $respuesta = $this->actingAs($this->cuenta)->get(route('cliente.tienda.index', ['categoria_id' => $this->juguetes->id]));

    expect(collect($respuesta->viewData('productos')->items())->pluck('nombre')->all())->toBe(['Pelota'])
        ->and($respuesta->viewData('conteoCategorias')->all())->toBe([
            ['id' => $this->alimento->id, 'nombre' => 'Alimento', 'total' => 2],
            ['id' => $this->juguetes->id, 'nombre' => 'Juguetes', 'total' => 1],
        ])
        ->and(collect($respuesta->viewData('chips'))->firstWhere('campo', 'categoria_id')['valor'])->toBe('Juguetes');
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
