<?php

use App\Models\Pedido;
use App\Models\Producto;
use App\Services\PedidoService;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('muestra solo productos activos publicados y disponibles para venta al público', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $publicado = ProductoFactory::new()->conStock(3)->create([
        'nombre' => 'Alimento publicado',
        'publicado_tienda' => true,
        'descripcion_tienda' => 'Alimento para mascotas.',
    ]);
    ProductoFactory::new()->conStock(3)->create([
        'nombre' => 'Producto oculto',
        'publicado_tienda' => false,
    ]);
    ProductoFactory::new()->conStock(3)->create([
        'nombre' => 'Producto interno',
        'publicado_tienda' => true,
        'uso_interno' => true,
    ]);
    ProductoFactory::new()->inactivo()->create([
        'nombre' => 'Producto inactivo',
        'publicado_tienda' => true,
    ]);

    $this->actingAs($cuenta)
        ->get(route('cliente.tienda.index'))
        ->assertOk()
        ->assertSee('Alimento publicado')
        ->assertSee('Alimento para mascotas.')
        ->assertDontSee('Producto oculto')
        ->assertDontSee('Producto interno')
        ->assertDontSee('Producto inactivo');

    expect($publicado->fresh())->toBeInstanceOf(Producto::class);
});

it('permite agregar un producto publicado al carrito y rechaza productos ocultos', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $publicado = ProductoFactory::new()->conStock(4)->create(['publicado_tienda' => true]);
    $oculto = ProductoFactory::new()->create(['publicado_tienda' => false]);

    $this->actingAs($cuenta)
        ->post(route('cliente.carrito.store'), [
            'producto_id' => $publicado->id,
            'cantidad' => '1.500',
        ])
        ->assertRedirect(route('cliente.carrito.index'))
        ->assertSessionHas('carrito', [$publicado->id => '1.500']);

    $this->actingAs($cuenta)
        ->post(route('cliente.carrito.store'), [
            'producto_id' => $oculto->id,
            'cantidad' => '1',
        ])
        ->assertNotFound();
});

it('crea el pedido con precios de la base, reserva de 30 minutos y orden de Checkout Pro', function (): void {
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDO123',
            'status' => 'created',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDO123',
        ], 201),
    ]);
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(12, 0));
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create([
        'precio_venta' => '80.00',
        'publicado_tienda' => true,
    ]);

    $this->actingAs($cuenta)
        ->withSession(['carrito' => [$producto->id => '2.500']])
        ->post(route('cliente.pedidos.store'))
        ->assertRedirect('https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDO123')
        ->assertSessionMissing('carrito');

    $pedido = Pedido::query()->with('detalles', 'pagoEnLinea')->sole();

    expect($pedido->user_id)->toBe($cuenta->id)
        ->and($pedido->estado)->toBe('pendiente_pago')
        ->and($pedido->total)->toBe('200.00')
        ->and($pedido->reservado_hasta->toDateTimeString())->toBe('2026-12-10 12:30:00')
        ->and($pedido->detalles)->toHaveCount(1)
        ->and($pedido->detalles->sole()->cantidad)->toBe('2.500')
        ->and($pedido->detalles->sole()->precio_unitario)->toBe('80.00')
        ->and($pedido->detalles->sole()->total)->toBe('200.00')
        ->and($pedido->pagoEnLinea->monto)->toBe(20000)
        ->and($pedido->pagoEnLinea->mp_order_id)->toBe('ORD01PEDIDO123');

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders'
        && $request->data()['total_amount'] === '200.00'
        && $request->data()['items'][0]['unit_price'] === '200.00'
        && $request->data()['items'][0]['quantity'] === 1
        && $request->data()['payer'] === ['email' => $cuenta->email]
        && $request->data()['expiration_time'] === 'PT30M'
        && $request->data()['config']['payment_method']['not_allowed_types'] === ['ticket', 'atm']);
});

it('no crea pedidos si los pagos en línea están deshabilitados', function (): void {
    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);
    Http::preventStrayRequests();
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);

    $this->actingAs($cuenta)
        ->withSession(['carrito' => [$producto->id => '1']])
        ->post(route('cliente.pedidos.store'))
        ->assertServiceUnavailable();

    $this->assertDatabaseCount('pedidos', 0);
    $this->assertDatabaseCount('pagos_en_linea', 0);
    Http::assertNothingSent();
});

it('impide consumir existencias ya reservadas por otro pedido', function (): void {
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDO',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDO',
        ], 201),
    ]);
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $primeraCuenta = UserFactory::new()->propietario()->create();
    $segundaCuenta = UserFactory::new()->propietario()->create();

    $this->actingAs($primeraCuenta)
        ->withSession(['carrito' => [$producto->id => '4']])
        ->post(route('cliente.pedidos.store'))
        ->assertRedirect();

    $this->actingAs($segundaCuenta)
        ->withSession(['carrito' => [$producto->id => '2']])
        ->from(route('cliente.carrito.index'))
        ->post(route('cliente.pedidos.store'))
        ->assertRedirect(route('cliente.carrito.index'))
        ->assertSessionHasErrors('carrito');

    $this->assertDatabaseCount('pedidos', 1);
    expect((float) $producto->lotes()->sole()->cantidad_disponible)->toBe(5.0);
});

it('muestra cantidades sin ceros no significativos y precios con un solo signo de pesos', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create([
        'nombre' => 'Croquetas premium',
        'publicado_tienda' => true,
        'precio_venta' => '150.00',
    ]);

    $this->actingAs($cuenta)
        ->get(route('cliente.tienda.index'))
        ->assertOk()
        ->assertSee('$150.00 MXN', false)
        ->assertDontSee('$$', false);

    $this->actingAs($cuenta)
        ->withSession(['carrito' => [$producto->id => '2.000']])
        ->get(route('cliente.carrito.index'))
        ->assertOk()
        ->assertSee('value="2"', false)
        ->assertSee('$300.00 MXN', false)
        ->assertSee('Existencia disponible: 5', false)
        ->assertDontSee('2.000', false)
        ->assertDontSee('$$', false);
});

it('avisa antes de llegar al máximo de productos por pedido y explica el rechazo', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(4)->create(['publicado_tienda' => true]);
    $carrito = fn (int $lineas): array => array_fill_keys(range(90001, 90000 + $lineas), '1.000');
    $maximo = PedidoService::MAX_LINEAS;

    $this->actingAs($cuenta)
        ->withSession(['carrito' => $carrito($maximo - 6)])
        ->get(route('cliente.tienda.index'))
        ->assertDontSee('productos distintos por pedido');

    $this->withSession(['carrito' => $carrito($maximo - 2)])
        ->get(route('cliente.carrito.index'))
        ->assertSee('puedes agregar 2 más');

    $this->withSession(['carrito' => $carrito($maximo)]);

    foreach ([route('cliente.tienda.index'), route('cliente.tienda.show', $producto)] as $url) {
        $this->get($url)->assertOk()->assertSee("Tu carrito llegó al máximo de {$maximo} productos distintos por pedido");
    }

    $this->post(route('cliente.carrito.store'), ['producto_id' => $producto->id, 'cantidad' => '1'])
        ->assertSessionHasErrors(['carrito' => "Tu carrito ya tiene {$maximo} productos distintos, el máximo por pedido. Quita uno o termina esta compra y haz otro pedido."]);

    expect(session('carrito'))->toHaveCount($maximo);
});

it('el personal ve la tienda publicada en modo de solo lectura', function (string $rol): void {
    $publicado = ProductoFactory::new()->conStock(3)->create(['nombre' => 'Alimento publicado', 'publicado_tienda' => true]);
    $oculto = ProductoFactory::new()->conStock(3)->create(['nombre' => 'Producto oculto', 'publicado_tienda' => false]);

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->get(route('portal.tienda.index'))
        ->assertOk()
        ->assertSee('Vista previa: así ven los clientes la tienda')
        ->assertSee(route('portal.tienda.show', $publicado))
        ->assertDontSee('Producto oculto')
        ->assertDontSee('/mi-cuenta/');

    $this->get(route('portal.tienda.show', $publicado))
        ->assertOk()
        ->assertSee('Alimento publicado')
        ->assertDontSee('Agregar al carrito')
        ->assertDontSee('/mi-cuenta/');

    $this->get(route('portal.tienda.show', $oculto))->assertNotFound();
})->with(['Administrador', 'Recepcionista', 'Veterinario']);

it('la vista previa no está disponible para clientes ni visitantes', function (): void {
    $this->get(route('portal.tienda.index'))->assertRedirect(route('login'));
    $this->actingAs(UserFactory::new()->propietario()->create())
        ->get(route('portal.tienda.index'))
        ->assertForbidden();
});

it('/productos lleva a cada cuenta a su catálogo', function (?string $rol, string $destino): void {
    if ($rol !== null) {
        $this->actingAs(UserFactory::new()->conRol($rol)->create());
    }

    $this->get('/productos')->assertRedirect(route($destino));
})->with([
    'visitante' => [null, 'login'],
    'cliente' => ['Propietario', 'cliente.tienda.index'],
    'Administrador' => ['Administrador', 'portal.inventario.index'],
    'Recepcionista' => ['Recepcionista', 'portal.tienda.index'],
    'Veterinario' => ['Veterinario', 'portal.tienda.index'],
]);
