<?php

/**
 * Devolución de pedidos en línea ya entregados (`DevolucionPedidoService`).
 *
 * Mercado Pago se simula con un estado en memoria: cada `POST …/refund`
 * aceptado suma al total reembolsado y la consulta de la orden lo refleja.
 */

use App\Models\Auditoria;
use App\Models\Devolucion;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Reembolso;
use App\Models\SolicitudDevolucionPedido;
use App\Models\User;
use App\Services\DevolucionPedidoService;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use App\Services\PedidoService;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    config(['mercadopago.access_token' => 'test-access-token', 'mercadopago.webhook_secret' => 'test-webhook-secret']);
    $this->mp = (object) ['reembolsos' => [], 'conDetalle' => true, 'alReembolsar' => null, 'consultaFalla' => false, 'referencia' => null, 'total' => 0];
    $mp = $this->mp;

    Http::preventStrayRequests();
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01DEV',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01DEV',
        ], 201),
        'api.mercadopago.com/v1/orders/ORD01DEV/refund' => function (Request $request) use ($mp) {
            $importe = $request->data()['transactions'][0]['amount'];

            if ($mp->alReembolsar !== null) {
                return ($mp->alReembolsar)($importe);
            }

            $mp->reembolsos[] = $importe;

            return Http::response(ordenDevuelta($mp), 201);
        },
        'api.mercadopago.com/v1/orders/ORD01DEV' => fn () => $mp->consultaFalla
            ? Http::response([], 500)
            : Http::response(ordenDevuelta($mp, consulta: true)),
    ]);
});

/**
 * @return array<string, mixed>
 */
function ordenDevuelta(object $mp, bool $consulta = false): array
{
    $suma = array_sum(array_map(fn (string $importe): int => (int) round((float) $importe * 100), $mp->reembolsos));
    $completa = $suma >= $mp->total;
    $detalle = $suma === 0 ? 'accredited' : ($completa ? 'refunded' : 'partially_refunded');
    $transacciones = ['payments' => [[
        'id' => 'PAY01DEV',
        'amount' => number_format($mp->total / 100, 2, '.', ''),
        'status' => $completa ? 'refunded' : 'processed',
        'status_detail' => $detalle,
    ]]];

    if (! $consulta || $mp->conDetalle) {
        $transacciones['refunds'] = array_map(fn (string $importe): array => [
            'transaction_id' => 'PAY01DEV', 'amount' => $importe, 'status' => 'processed',
        ], $mp->reembolsos);
    }

    return [
        'id' => 'ORD01DEV',
        'status' => $completa ? 'refunded' : 'processed',
        'status_detail' => $detalle,
        'currency' => 'MXN',
        'external_reference' => $mp->referencia,
        'transactions' => $transacciones,
    ];
}

/**
 * Pedido pagado, preparado y entregado por la vía normal.
 *
 * @return array{0: Pedido, 1: Producto, 2: User}
 */
function pedidoEntregado(object $mp, string $cantidad = '3', string $precio = '33.33'): array
{
    $administrador = UserFactory::new()->administrador()->create();
    $producto = ProductoFactory::new()->conStock(10)->create(['publicado_tienda' => true, 'precio_venta' => $precio]);
    $servicio = app(PedidoService::class);
    $pedido = $servicio->crear(UserFactory::new()->propietario()->create(), [$producto->id => $cantidad]);
    $pago = $pedido->pagoEnLinea;
    $mp->referencia = $pago->external_reference;
    $mp->total = $pago->monto;
    app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01DEV');
    $servicio->marcarListo($pedido->id, $administrador);
    $servicio->entregar($pedido->id, $administrador);

    return [$pedido->fresh(), $producto, $administrador];
}

/**
 * @return array<string, mixed>
 */
function datosDevolucionPedido(Pedido $pedido, string $cantidad, string $destino = 'reingreso', array $extra = []): array
{
    return [
        'clave' => (string) Str::uuid(),
        'motivo' => 'Producto sin abrir',
        'lineas' => [$pedido->venta->detalles()->value('id') => ['cantidad' => $cantidad, 'destino' => $destino]],
        ...$extra,
    ];
}

function existenciaDe(Producto $producto): float
{
    return (float) $producto->lotes()->sum('cantidad_disponible');
}

/**
 * Reembolsos enviados a Mercado Pago como `[importe, clave de idempotencia]`.
 *
 * @return list<array{0: string, 1: string}>
 */
function reembolsosEnviados(): array
{
    return Http::recorded(fn (Request $request): bool => str_ends_with($request->url(), '/refund'))
        ->map(fn (array $par): array => [$par[0]->data()['transactions'][0]['amount'], $par[0]->header('X-Idempotency-Key')[0]])
        ->values()
        ->all();
}

it('devuelve por partes con importes exactos y deja el pedido reembolsado al completar', function (bool $conDetalle): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $this->mp->conDetalle = $conDetalle;
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);

    expect(existenciaDe($producto))->toBe(7.0);

    $this->actingAs($administrador)->post($ruta, datosDevolucionPedido($pedido, '1'))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_ENTREGADO)
        ->and($pedido->venta->fresh()->estado)->toBe('devuelta_parcial')
        ->and($pedido->pagoEnLinea->fresh()->estado_mp)->toBe('approved')
        ->and(existenciaDe($producto))->toBe(8.0);

    $this->post($ruta, datosDevolucionPedido($pedido, '1', 'merma'))->assertSessionHasNoErrors();
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasNoErrors();

    expect(array_column(reembolsosEnviados(), 0))->toBe(['33.33', '33.33', '33.33'])
        ->and(count(array_unique(array_column(reembolsosEnviados(), 1))))->toBe(3)
        ->and((float) Reembolso::query()->where('metodo', 'mercado_pago')->sum('monto'))->toBe(99.99)
        ->and(Reembolso::query()->whereNotNull('caja_id')->exists())->toBeFalse()
        ->and(existenciaDe($producto))->toBe(9.0)
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and($pedido->venta->fresh()->estado)->toBe('devuelta')
        ->and($pedido->pagoEnLinea->fresh()->estado_mp)->toBe('refunded')
        ->and(Devolucion::query()->latest('id')->first()->autorizado_por)->toBe($administrador->id);

    // El aviso posterior de Mercado Pago no duplica nada.
    app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01DEV');
    app(PedidoPagoProcessor::class)->reembolsado($pedido->pagoEnLinea->fresh());

    expect(Devolucion::query()->count())->toBe(3)->and(existenciaDe($producto))->toBe(9.0);
})->with(['la consulta detalla los reembolsos' => true, 'la consulta no los detalla' => false]);

it('no reembolsa más de lo vendido, fuera de plazo ni antes de entregar', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);
    $this->actingAs($administrador);

    $this->post($ruta, datosDevolucionPedido($pedido, '4'))->assertSessionHasErrors();
    $this->post($ruta, datosDevolucionPedido($pedido, '0'))->assertSessionHasErrors('lineas');

    $pedido->update(['estado' => Pedido::ESTADO_LISTO_PARA_RECOGER]);
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasErrors('lineas');

    $pedido->update(['estado' => Pedido::ESTADO_ENTREGADO]);
    $this->travelTo(Carbon::parse('2027-01-10 00:00:00'));
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasErrors('lineas');

    expect(reembolsosEnviados())->toBe([])->and(SolicitudDevolucionPedido::query()->exists())->toBeFalse();
});

it('ignora el segundo envío del mismo formulario', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $datos = datosDevolucionPedido($pedido, '1');
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);

    $this->actingAs($administrador)->post($ruta, $datos)->assertSessionHasNoErrors();
    $this->post($ruta, $datos)->assertSessionHasErrors('lineas');

    expect(reembolsosEnviados())->toHaveCount(1)->and(Devolucion::query()->count())->toBe(1);
});

it('tras un corte de red queda pendiente, bloquea otra devolución y no reembolsa dos veces', function (bool $conDetalle): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $this->mp->conDetalle = $conDetalle;
    // Mercado Pago hace el reembolso, pero la respuesta se pierde y la consulta falla.
    $this->mp->alReembolsar = function (string $importe): void {
        if ($this->mp->reembolsos === []) {
            $this->mp->reembolsos[] = $importe;
        }
        $this->mp->consultaFalla = true;
        throw new ConnectionException('Tiempo de espera agotado');
    };
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);

    $this->actingAs($administrador)->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasNoErrors();
    $solicitud = SolicitudDevolucionPedido::query()->sole();
    $enviados = count(reembolsosEnviados());

    expect($solicitud->estaPendiente())->toBeTrue()
        ->and(Devolucion::query()->exists())->toBeFalse()
        ->and(existenciaDe($producto))->toBe(7.0);

    $this->get(route('portal.pedidos.show', $pedido))->assertOk()->assertSee('Reembolso por confirmar')->assertSee('Comprobar reembolso');
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasErrors(['lineas' => DevolucionPedidoService::MENSAJE_PENDIENTE]);

    $comprobar = route('portal.pedidos.devoluciones.comprobar', [$pedido, $solicitud]);
    $this->patch($comprobar)->assertSessionHasErrors('devolucion');
    expect($solicitud->fresh()->estaPendiente())->toBeTrue();

    $this->mp->consultaFalla = false;
    $this->patch($comprobar)->assertSessionHas('success');
    $this->patch($comprobar);

    expect(reembolsosEnviados())->toHaveCount($enviados)
        ->and($solicitud->fresh()->estado)->toBe(SolicitudDevolucionPedido::ESTADO_ACREDITADA)
        ->and(Devolucion::query()->sole()->total)->toBe('33.33')
        ->and(existenciaDe($producto))->toBe(8.0);
})->with(['con detalle' => true, 'sin detalle' => false]);

it('reintenta con la misma clave si el reembolso no llegó a hacerse', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $this->mp->alReembolsar = fn () => throw new ConnectionException('Sin conexión');

    $this->actingAs($administrador)->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'));
    $solicitud = SolicitudDevolucionPedido::query()->sole();
    expect($solicitud->estaPendiente())->toBeTrue();

    $this->mp->alReembolsar = null;
    $this->patch(route('portal.pedidos.devoluciones.comprobar', [$pedido, $solicitud]))->assertSessionHas('success');

    expect(array_unique(array_column(reembolsosEnviados(), 1)))->toBe([$solicitud->claveIdempotencia()])
        ->and($this->mp->reembolsos)->toBe(['33.33'])
        ->and(Devolucion::query()->count())->toBe(1);
});

it('un rechazo de Mercado Pago cierra la solicitud sin tocar dinero ni inventario', function (): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $this->mp->alReembolsar = fn () => Http::response(['errors' => [['code' => 'insufficient_funds']]], 400);
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);

    $this->actingAs($administrador)->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasErrors('lineas');

    expect(SolicitudDevolucionPedido::query()->sole()->estado)->toBe(SolicitudDevolucionPedido::ESTADO_RECHAZADA)
        ->and(Devolucion::query()->exists())->toBeFalse()
        ->and($pedido->venta->fresh()->estado)->toBe('pagada')
        ->and(existenciaDe($producto))->toBe(7.0);

    $this->mp->alReembolsar = null;
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasNoErrors();
    expect(Devolucion::query()->count())->toBe(1);
});

it('un conflicto de clave repetida o de reembolso en proceso queda pendiente', function (int $estado, string $codigo): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $this->mp->alReembolsar = fn () => Http::response(['errors' => [['code' => $codigo]]], $estado);

    $this->actingAs($administrador)
        ->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'))
        ->assertSessionHasNoErrors();

    expect(SolicitudDevolucionPedido::query()->sole()->estaPendiente())->toBeTrue()
        ->and(Devolucion::query()->exists())->toBeFalse();
})->with([[409, 'idempotency_key_already_used'], [400, 'order_refund_already_in_process']]);

it('no envía nada si Mercado Pago no responde o ya registra un reembolso ajeno', function (bool $falla, array $reembolsos, bool $conDetalle): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $this->mp->consultaFalla = $falla;
    $this->mp->reembolsos = $reembolsos;
    $this->mp->conDetalle = $conDetalle;

    $this->actingAs($administrador)
        ->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'))
        ->assertSessionHasErrors('lineas');

    expect(reembolsosEnviados())->toBe([])
        ->and(SolicitudDevolucionPedido::query()->sole()->estado)->toBe(SolicitudDevolucionPedido::ESTADO_RECHAZADA);
})->with([
    'sin respuesta' => [true, [], true],
    'reembolso ajeno' => [false, ['33.33'], true],
    'reembolso ajeno sin importe' => [false, ['10.00'], false],
]);

it('el aviso de Mercado Pago concluye la devolución pendiente', function (string $cantidad, string $estadoPedido): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $this->mp->alReembolsar = function (string $importe) {
        $this->mp->reembolsos = [$importe];
        $this->mp->consultaFalla = true;

        return Http::response([], 502);
    };
    $this->actingAs($administrador)->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, $cantidad));
    $this->mp->consultaFalla = false;

    foreach (['aviso-1', 'aviso-2'] as $requestId) {
        $marca = (string) now()->getTimestampMs();
        $firma = hash_hmac('sha256', "id:ord01dev;request-id:{$requestId};ts:{$marca};", 'test-webhook-secret');
        $this->postJson('/webhooks/mercado-pago?data.id=ORD01DEV&type=order', ['type' => 'order', 'data' => ['id' => 'ORD01DEV']], [
            'x-request-id' => $requestId,
            'x-signature' => "ts={$marca},v1={$firma}",
        ])->assertOk();
    }

    expect(SolicitudDevolucionPedido::query()->sole()->estado)->toBe(SolicitudDevolucionPedido::ESTADO_ACREDITADA)
        ->and(Devolucion::query()->count())->toBe(1)
        ->and($pedido->fresh()->estado)->toBe($estadoPedido)
        ->and(existenciaDe($producto))->toBe(7.0 + (float) $cantidad);
})->with(['parcial' => ['1', 'entregado'], 'total' => ['3', 'reembolsado']]);

it('un reembolso total hecho en el panel solo registra lo que faltaba por devolver', function (): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $this->actingAs($administrador)->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'));
    $this->mp->reembolsos[] = '66.66';

    app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01DEV');

    expect(Devolucion::query()->orderBy('id')->pluck('total')->all())->toBe(['33.33', '66.66'])
        ->and((float) Reembolso::query()->sum('monto'))->toBe(99.99)
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and(existenciaDe($producto))->toBe(8.0);
});

it('si el lote no admite el reingreso registra el dinero y deja la mercancía por conciliar', function (): void {
    [$pedido, $producto, $administrador] = pedidoEntregado($this->mp);
    $producto->lotes()->update(['cantidad_disponible' => 10]);

    $this->actingAs($administrador)
        ->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'))
        ->assertSessionHasNoErrors();

    expect(Devolucion::query()->sole()->detalles()->sole()->reingresa_inventario)->toBeFalse()
        ->and(existenciaDe($producto))->toBe(10.0)
        ->and(Auditoria::query()->where('accion', 'pedido_devolucion_reingreso_por_conciliar')->count())->toBe(1);
});

it('la recepcionista necesita la contraseña de un administrador', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $ruta = route('portal.pedidos.devoluciones.store', $pedido);
    $this->actingAs($recepcionista);

    $this->get(route('portal.pedidos.devoluciones.create', $pedido))->assertOk()->assertSee('Autorización del administrador');
    $this->post($ruta, datosDevolucionPedido($pedido, '1'))->assertSessionHasErrors('autorizador_password');
    $this->post($ruta, datosDevolucionPedido($pedido, '1', extra: ['autorizador_id' => $administrador->id, 'autorizador_password' => 'incorrecta']))
        ->assertSessionHasErrors('autorizador_password');
    expect(reembolsosEnviados())->toBe([]);

    $this->post($ruta, datosDevolucionPedido($pedido, '1', extra: ['autorizador_id' => $administrador->id, 'autorizador_password' => 'password']))
        ->assertSessionHasNoErrors();

    expect(Devolucion::query()->sole())
        ->usuario_id->toBe($recepcionista->id)
        ->autorizado_por->toBe($administrador->id);
});

it('solo un administrador resuelve a mano y la consulta a Mercado Pago prevalece', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $this->mp->alReembolsar = fn () => Http::response(['errors' => [['code' => 'idempotency_key_already_used']]], 409);
    $this->actingAs($administrador)->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'));
    $solicitud = SolicitudDevolucionPedido::query()->sole();
    $resolver = route('portal.pedidos.devoluciones.resolver', [$pedido, $solicitud]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())->patch($resolver, ['reembolsada' => '1'])->assertForbidden();
    $this->actingAs($administrador)->patch($resolver, ['reembolsada' => '1'])->assertSessionHasErrors('devolucion');
    expect($solicitud->fresh()->estaPendiente())->toBeTrue();

    $this->patch($resolver, ['reembolsada' => '0'])->assertSessionHasNoErrors();
    expect($solicitud->fresh()->estado)->toBe(SolicitudDevolucionPedido::ESTADO_RECHAZADA)
        ->and(Devolucion::query()->exists())->toBeFalse();
});

it('no expone devoluciones a otros roles ni solicitudes de otro pedido', function (): void {
    [$pedido, , $administrador] = pedidoEntregado($this->mp);
    $this->actingAs($administrador)->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'));
    $solicitud = SolicitudDevolucionPedido::query()->sole();
    $otro = Pedido::query()->create(['folio' => 'PED-OTRO', 'user_id' => $pedido->user_id, 'estado' => 'entregado', 'total' => '10.00']);

    $this->patch(route('portal.pedidos.devoluciones.comprobar', [$otro, $solicitud]))->assertNotFound();
    $this->get(route('portal.pedidos.devoluciones.create', $otro))->assertNotFound();

    foreach (['veterinario', 'propietario'] as $rol) {
        $this->actingAs(UserFactory::new()->{$rol}()->create())
            ->post(route('portal.pedidos.devoluciones.store', $pedido), datosDevolucionPedido($pedido, '1'))
            ->assertForbidden();
    }

    expect(PagoEnLinea::query()->sole()->estado_mp)->toBe('approved');
});
