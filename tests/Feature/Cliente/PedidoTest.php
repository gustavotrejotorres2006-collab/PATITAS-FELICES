<?php

use App\Models\Pedido;
use App\Models\Venta;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use App\Services\PedidoService;
use App\Services\ReservaInventarioService;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDOTEST',
        ], 201),
    ]);
});

it('registra el pago aprobado como venta en línea y consume el lote FEFO sin caja', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create([
        'precio_venta' => '80.00',
        'publicado_tienda' => true,
    ]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '2.500']);
    $pago = $pedido->pagoEnLinea;
    $pago->forceFill([
        'mp_payment_id' => '12345',
        'estado_mp' => 'approved',
    ])->save();

    app(PedidoPagoProcessor::class)->aprobado($pago->fresh());

    $pedido->refresh();
    $venta = Venta::query()->with('detalles.lotes')->sole();
    $lote = $producto->lotes()->sole();

    expect($pedido->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and($pedido->venta_id)->toBe($venta->id)
        ->and($venta->canal)->toBe('en_linea')
        ->and($venta->caja_id)->toBeNull()
        ->and($venta->usuario_id)->toBeNull()
        ->and($venta->total)->toBe('200.00')
        ->and($venta->pagos()->sole()->metodo)->toBe('mercado_pago')
        ->and($venta->pagos()->sole()->referencia)->toBe('12345')
        ->and($venta->detalles->sole()->lotes->sole()->lote_id)->toBe($lote->id)
        ->and((float) $lote->fresh()->cantidad_disponible)->toBe(2.5);

    $this->assertDatabaseHas('pagos', [
        'venta_id' => $venta->id,
        'metodo' => 'mercado_pago',
        'monto' => '200.00',
        'referencia' => '12345',
    ]);
});

it('cancela y solicita reembolso si el pago se aprueba después de agotarse las existencias', function (): void {
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDOTEST',
        ], 201),
        'api.mercadopago.com/v1/orders/ORD01PEDIDOTEST/refund' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'status' => 'refunded',
            'status_detail' => 'refunded',
            'transactions' => ['refunds' => [[
                'id' => 'REF01PEDIDOTEST',
                'transaction_id' => '12345',
                'amount' => '80.00',
                'status' => 'processed',
            ]]],
        ], 201),
    ]);
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(1)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);
    $pago = $pedido->pagoEnLinea;
    $pago->forceFill([
        'mp_payment_id' => '12345',
        'estado_mp' => 'approved',
    ])->save();
    $producto->lotes()->sole()->update([
        'cantidad_disponible' => 0,
        'estado' => 'agotado',
    ]);

    app(PedidoPagoProcessor::class)->aprobado($pago->fresh());

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and($pedido->fresh()->cancelado_motivo)->toBe('sin_existencias');
    $this->assertDatabaseCount('ventas', 0);
    Http::assertSent(fn (Request $request): bool => str_ends_with(
        $request->url(),
        '/v1/orders/ORD01PEDIDOTEST/refund',
    ) && $request->hasHeader('X-Idempotency-Key', $pago->idempotency_key.'-sin-existencias')
        && $request->body() === '');
});

it('no permite que una cuenta consulte el pedido de otra', function (): void {
    $pedido = PedidoFactory::new()->create();
    $otraCuenta = UserFactory::new()->propietario()->create();

    $this->actingAs($otraCuenta)
        ->get(route('cliente.pedidos.show', $pedido))
        ->assertNotFound();
});

it('muestra el recibo animado solo al volver de Mercado Pago con el pago aprobado', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1.000']);
    $pedido->pagoEnLinea->forceFill([
        'mp_payment_id' => '98765',
        'estado_mp' => 'approved',
        'aprobado_at' => now(),
        'payload_resumen' => ['payment_type_id' => 'credit_card'],
    ])->save();

    $this->actingAs($cuenta)
        ->get(route('cliente.pedidos.show', $pedido))
        ->assertOk()
        ->assertDontSee('recibo-pago-titulo', false);

    $this->actingAs($cuenta)
        ->withSession(['pago_retorno' => true])
        ->get(route('cliente.pedidos.show', $pedido))
        ->assertOk()
        ->assertSee('Pago exitoso')
        ->assertSee('98765')
        ->assertSee('Tarjeta de crédito');
});

it('confirma el pedido al volver de Mercado Pago consultando la orden registrada, no la URL', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create([
        'precio_venta' => '80.00',
        'publicado_tienda' => true,
    ]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);
    $pago = $pedido->pagoEnLinea;

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01PEDIDOTEST' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'status' => 'processed',
            'currency' => 'MXN',
            'external_reference' => $pago->external_reference,
            'transactions' => ['payments' => [[
                'id' => 'PAY01RETORNO',
                'amount' => '80.00',
                'status' => 'processed',
                'status_detail' => 'accredited',
                'payment_method' => ['id' => 'master', 'type' => 'debit_card'],
            ]]],
        ]),
    ]);

    $this->actingAs($cuenta)
        ->get(route('cliente.pagos.retorno', [
            'external_reference' => $pago->external_reference,
            'order_id' => 'ORD01AJENA',
            'status' => 'rejected',
        ]))
        ->assertRedirect(route('cliente.pedidos.show', $pedido));

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), 'ORD01AJENA'));

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and($pago->fresh()->mp_payment_id)->toBe('PAY01RETORNO')
        ->and($pago->fresh()->datosRecibo()['metodo'])->toBe('Tarjeta de débito');
});

it('rechaza un identificador de orden mal formado en el retorno', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);

    $this->actingAs($cuenta)
        ->get(route('cliente.pagos.retorno', [
            'external_reference' => $pedido->pagoEnLinea->external_reference,
            'order_id' => '../v1/payments/1',
        ]))
        ->assertSessionHasErrors('order_id');

    Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/v1/orders/'));
});

it('no muestra el recibo si el pago no está aprobado aunque exista el aviso de retorno', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1.000']);

    $this->actingAs($cuenta)
        ->withSession(['pago_retorno' => true])
        ->get(route('cliente.pedidos.show', $pedido))
        ->assertOk()
        ->assertDontSee('Pago exitoso');
});

it('libera las reservas vencidas una sola vez', function (): void {
    $pedido = PedidoFactory::new()->create([
        'reservado_hasta' => now()->subSecond(),
    ]);

    expect(app(PedidoService::class)->liberarReservasVencidas())->toBe(1)
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_CANCELADO)
        ->and($pedido->fresh()->cancelado_motivo)->toBe('expirado')
        ->and(app(PedidoService::class)->liberarReservasVencidas())->toBe(0);
});

it('permite a recepción preparar y entregar un pedido pagado con auditoría', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $pedido = PedidoFactory::new()->create([
        'estado' => Pedido::ESTADO_PAGADO,
        'reservado_hasta' => null,
    ]);

    $this->actingAs($recepcionista)
        ->get(route('portal.pedidos.index'))
        ->assertOk()
        ->assertSee($pedido->folio);

    $this->actingAs($recepcionista)
        ->patch(route('portal.pedidos.listo', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    $this->actingAs($recepcionista)
        ->patch(route('portal.pedidos.entregar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_ENTREGADO)
        ->and($pedido->fresh()->entregado_por)->toBe($recepcionista->id)
        ->and($pedido->fresh()->entregado_at)->not->toBeNull();
    $this->assertDatabaseHas('auditoria', [
        'accion' => 'pedido_entregado',
        'entidad' => 'pedido',
        'entidad_id' => $pedido->id,
        'user_id' => $recepcionista->id,
    ]);
});

it('permite cancelar a recepción solo pedidos pendientes y libera su reserva', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $pedido = PedidoFactory::new()->create();
    $pedido->detalles()->create([
        'producto_id' => $producto->id,
        'cantidad' => '3.000',
        'precio_unitario' => '80.00',
        'total' => '240.00',
    ]);

    expect(app(ReservaInventarioService::class)->existenciaDisponibleTienda([$producto->id])[$producto->id])->toBe(2000);

    $this->actingAs($recepcionista)
        ->patch(route('portal.pedidos.cancelar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_CANCELADO)
        ->and(app(ReservaInventarioService::class)->existenciaDisponibleTienda([$producto->id])[$producto->id])->toBe(5000);
});

it('deniega a recepción reembolsar y evita cancelar un pedido pagado', function (): void {
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $pedido = PedidoFactory::new()->create(['estado' => Pedido::ESTADO_PAGADO]);

    $this->actingAs($recepcionista)
        ->patch(route('portal.pedidos.reembolsar', $pedido))
        ->assertForbidden();

    $this->actingAs($recepcionista)
        ->from(route('portal.pedidos.show', $pedido))
        ->patch(route('portal.pedidos.cancelar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasErrors('pedido');

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO);
});

it('reembolsa un pedido desde administración y reingresa existencias a los lotes', function (): void {
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDOTEST',
        ], 201),
        'api.mercadopago.com/v1/orders/ORD01PEDIDOTEST/refund' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'status' => 'refunded',
            'status_detail' => 'refunded',
            'transactions' => ['refunds' => [[
                'id' => 'REF01PEDIDOTEST',
                'transaction_id' => '12345',
                'amount' => '80.00',
                'status' => 'processed',
            ]]],
        ], 201),
    ]);
    $cuenta = UserFactory::new()->propietario()->create();
    $administrador = UserFactory::new()->administrador()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '2']);
    $pago = $pedido->pagoEnLinea;
    $pago->forceFill([
        'mp_payment_id' => '12345',
        'estado_mp' => 'approved',
    ])->save();
    app(PedidoPagoProcessor::class)->aprobado($pago->fresh());

    expect((float) $producto->lotes()->sole()->fresh()->cantidad_disponible)->toBe(3.0);

    $this->actingAs($administrador)
        ->patch(route('portal.pedidos.reembolsar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and($pago->fresh()->estado_mp)->toBe('refunded')
        ->and($pago->fresh()->reembolsado_at)->not->toBeNull()
        ->and((float) $producto->lotes()->sole()->fresh()->cantidad_disponible)->toBe(5.0);

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'pedido_reembolsado',
        'entidad' => 'pedido',
        'entidad_id' => $pedido->id,
        'user_id' => $administrador->id,
    ]);

    app(PedidoPagoProcessor::class)->reembolsado($pago->fresh());

    expect((float) $producto->lotes()->sole()->fresh()->cantidad_disponible)->toBe(5.0);
});

it('procesa desde Mercado Pago el pedido asociado y aplica la venta una sola vez', function (): void {
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDOTEST',
        ], 201),
    ]);
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(2)->create(['publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);
    $pago = $pedido->pagoEnLinea;

    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01PEDIDOTEST',
        ], 201),
        'api.mercadopago.com/v1/orders/ORD01PEDIDOTEST' => Http::response([
            'id' => 'ORD01PEDIDOTEST',
            'status' => 'processed',
            'status_detail' => 'accredited',
            'currency' => 'MXN',
            'total_amount' => '80.00',
            'total_paid_amount' => '80.00',
            'external_reference' => $pago->external_reference,
            'transactions' => ['payments' => [[
                'id' => 'PAY01PEDIDOTEST',
                'amount' => '80.00',
                'paid_amount' => '80.00',
                'status' => 'processed',
                'status_detail' => 'accredited',
                'payment_method' => ['id' => 'visa', 'type' => 'credit_card'],
            ]]],
        ]),
    ]);

    $servicioPagos = app(PagoEnLineaService::class);

    expect($servicioPagos->procesarNotificacionOrden('ORD01PEDIDOTEST', $pago->external_reference))->toBe('procesado')
        ->and($servicioPagos->procesarNotificacionOrden('ORD01PEDIDOTEST', $pago->external_reference))->toBe(PagoEnLineaService::RESULTADO_SIN_CAMBIOS)
        ->and($pago->fresh()->mp_payment_id)->toBe('PAY01PEDIDOTEST')
        ->and($pago->fresh()->payload_resumen['payment_type_id'])->toBe('credit_card')
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and(Venta::query()->count())->toBe(1)
        ->and((float) $producto->lotes()->sole()->fresh()->cantidad_disponible)->toBe(1.0);
});

it('ejecuta el comando opcional para liberar reservas vencidas', function (): void {
    PedidoFactory::new()->create(['reservado_hasta' => now()->subSecond()]);

    $this->artisan('pagos:liberar-vencidas')
        ->expectsOutput('Se liberaron 1 reservas vencidas.')
        ->assertExitCode(0);
});

it('envía a Mercado Pago la cantidad sin decimales sobrantes', function (string $cantidad, string $esperada): void {
    config(['mercadopago.access_token' => 'test-access-token', 'mercadopago.webhook_secret' => 'test-webhook-secret']);
    Http::preventStrayRequests();
    Http::fake(['api.mercadopago.com/v1/orders' => Http::response([
        'id' => 'ORD01CANTIDAD',
        'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01CANTIDAD',
    ], 201)]);
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true, 'nombre' => 'Sobre de 85 g']);

    app(PedidoService::class)->crear(UserFactory::new()->propietario()->create(), [$producto->id => $cantidad]);

    Http::assertSent(fn ($request): bool => $request->data()['items'][0]['title'] === 'Sobre de 85 g × '.$esperada);
})->with([
    'una unidad' => ['1.000', '1'],
    'fraccionaria' => ['1.500', '1.5'],
]);
