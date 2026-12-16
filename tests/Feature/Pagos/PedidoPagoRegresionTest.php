<?php

use App\Models\Auditoria;
use App\Models\Devolucion;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\Venta;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\PedidoPagoProcessor;
use App\Services\PedidoService;
use App\Services\ReporteVentasService;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Database\Factories\PedidoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(Carbon::parse('2026-12-10 12:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'api.mercadopago.com/v1/orders' => function () {
            $id = 'ORD'.(string) Str::ulid();

            return Http::response([
                'id' => $id,
                'status' => 'created',
                'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id='.$id,
            ], 201);
        },
    ]);
});

/**
 * Convierte el pago en uno heredado de la API de Preferences (sin orden), el
 * único caso en el que se aplican los avisos `payment`; así estas pruebas
 * siguen cubriendo las transiciones compartidas con los avisos `order`.
 */
function comoPagoHeredadoRegresion(PagoEnLinea $pago): void
{
    $pago->forceFill([
        'mp_order_id' => null,
        'preference_id' => 'preferencia-heredada-'.$pago->getKey(),
    ])->save();
}

/**
 * Respuesta de `POST /v1/orders/{id}/refund` para un reembolso total acreditado.
 *
 * @return array<string, mixed>
 */
function respuestaReembolsoOrdenRegresion(): array
{
    return [
        'status' => 'refunded',
        'status_detail' => 'refunded',
        'transactions' => ['refunds' => [['id' => 'REF01REGRESION', 'status' => 'processed']]],
    ];
}

/**
 * Detalle de pago que devolvería la API de Mercado Pago para un pedido.
 *
 * @return array<string, mixed>
 */
function detallePagoPedidoRegresion(PagoEnLinea $pago, string $paymentId, string $estado): array
{
    return [
        'id' => $paymentId,
        'status' => $estado,
        'status_detail' => 'accredited',
        'payment_method_id' => 'visa',
        'payment_type_id' => 'credit_card',
        'currency_id' => 'MXN',
        'transaction_amount' => $pago->monto / 100,
        'external_reference' => $pago->external_reference,
    ];
}

/**
 * Crea un pedido de la tienda con su pago aprobado y su venta en línea.
 *
 * @return array{pedido: Pedido, pago: PagoEnLinea, producto: Producto}
 */
function pedidoPagadoRegresion(string $estado = Pedido::ESTADO_PAGADO): array
{
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create([
        'precio_venta' => '80.00',
        'publicado_tienda' => true,
    ]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '2']);
    $pago = $pedido->pagoEnLinea;
    $pago->forceFill(['mp_payment_id' => '12345', 'estado_mp' => 'approved'])->save();
    app(PedidoPagoProcessor::class)->aprobado($pago->fresh());

    if ($estado !== Pedido::ESTADO_PAGADO) {
        $pedido->refresh()->update(['estado' => $estado]);
    }

    return ['pedido' => $pedido->refresh(), 'pago' => $pago->refresh(), 'producto' => $producto];
}

function existenciaRegresion(Producto $producto): float
{
    return (float) $producto->lotes()->sole()->fresh()->cantidad_disponible;
}

it('aplica un pago aprobado con otro identificador después de un intento rechazado', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['precio_venta' => '80.00', 'publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);
    $pago = $pedido->pagoEnLinea;

    comoPagoHeredadoRegresion($pago);
    Http::fake([
        'api.mercadopago.com/v1/payments/111' => Http::response(detallePagoPedidoRegresion($pago, '111', 'rejected')),
        'api.mercadopago.com/v1/payments/222' => Http::response(detallePagoPedidoRegresion($pago, '222', 'approved')),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->procesarNotificacion('111'))->toBe('procesado')
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_CANCELADO)
        ->and($servicio->procesarNotificacion('222'))->toBe('procesado');

    $venta = Venta::query()->with('pagos')->sole();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and($pedido->fresh()->venta_id)->toBe($venta->id)
        ->and($pago->fresh()->mp_payment_id)->toBe('222')
        ->and($pago->fresh()->estado_mp)->toBe('approved')
        ->and($venta->pagos->sole()->referencia)->toBe('222')
        ->and(existenciaRegresion($producto))->toBe(4.0);
});

it('no sustituye un pago ya aprobado ni deja que un rechazo atrasado cancele un intento en proceso', function (): void {
    ['pedido' => $pedido, 'pago' => $pago] = pedidoPagadoRegresion();
    $pendiente = PedidoFactory::new()->create();
    $pagoPendiente = app(PagoEnLineaService::class)->registrarPago($pendiente, 10000);
    $pagoPendiente->forceFill(['mp_payment_id' => '333', 'estado_mp' => 'in_process'])->save();

    comoPagoHeredadoRegresion($pago);
    comoPagoHeredadoRegresion($pagoPendiente);
    Http::fake([
        'api.mercadopago.com/v1/payments/999' => Http::response(detallePagoPedidoRegresion($pago, '999', 'approved')),
        'api.mercadopago.com/v1/payments/444' => Http::response(detallePagoPedidoRegresion($pagoPendiente, '444', 'rejected')),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->procesarNotificacion('999'))->toBe(PagoEnLineaService::RESULTADO_PAGO_ID_DISTINTO)
        ->and($pago->fresh()->mp_payment_id)->toBe('12345')
        ->and(Venta::query()->count())->toBe(1)
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and($servicio->procesarNotificacion('444'))->toBe(PagoEnLineaService::RESULTADO_TRANSICION_IGNORADA)
        ->and($pagoPendiente->fresh()->mp_payment_id)->toBe('333')
        ->and($pendiente->fresh()->estado)->toBe(Pedido::ESTADO_PENDIENTE_PAGO);
});

it('reembolsa un pedido listo con devolución por Mercado Pago, reingreso y resta en el reporte', function (): void {
    Http::fake([
        'api.mercadopago.com/v1/orders/*/refund' => Http::response(respuestaReembolsoOrdenRegresion(), 201),
    ]);
    ['pedido' => $pedido, 'pago' => $pago, 'producto' => $producto] = pedidoPagadoRegresion(Pedido::ESTADO_LISTO_PARA_RECOGER);
    $administrador = UserFactory::new()->administrador()->create();

    expect(existenciaRegresion($producto))->toBe(3.0);

    $this->actingAs($administrador)
        ->patch(route('portal.pedidos.reembolsar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasNoErrors();

    $devolucion = Devolucion::query()->with(['reembolsos', 'detalles'])->sole();
    $reembolso = $devolucion->reembolsos->sole();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and($pago->fresh()->estado_mp)->toBe('refunded')
        ->and(existenciaRegresion($producto))->toBe(5.0)
        ->and($devolucion->venta_id)->toBe($pedido->venta_id)
        ->and($devolucion->usuario_id)->toBe($administrador->id)
        ->and($devolucion->total)->toBe('160.00')
        ->and($devolucion->detalles->sole()->reingresa_inventario)->toBeTrue()
        ->and($reembolso->metodo)->toBe('mercado_pago')
        ->and($reembolso->caja_id)->toBeNull()
        ->and($reembolso->monto)->toBe('160.00')
        ->and($reembolso->pago_id)->toBe(Venta::query()->sole()->pagos()->sole()->id)
        ->and(Venta::query()->sole()->estado)->toBe(VentaService::ESTADO_DEVUELTA);

    $reporte = app(ReporteVentasService::class)->generar(CarbonImmutable::today(), CarbonImmutable::today());
    $mercadoPago = collect($reporte['metodos'])->firstWhere('metodo', 'mercado_pago');

    expect($reporte['resumen']['vendido'])->toBe(16000)
        ->and($reporte['resumen']['reembolsado'])->toBe(16000)
        ->and($reporte['resumen']['neto'])->toBe(0)
        ->and($mercadoPago['neto'])->toBe(0);

    app(PedidoPagoProcessor::class)->reembolsado($pago->fresh());

    expect(Devolucion::query()->count())->toBe(1)
        ->and(existenciaRegresion($producto))->toBe(5.0);
});

it('registra el reembolso de un pedido entregado sin reingresar inventario y lo deja por conciliar', function (): void {
    ['pedido' => $pedido, 'pago' => $pago, 'producto' => $producto] = pedidoPagadoRegresion(Pedido::ESTADO_ENTREGADO);

    comoPagoHeredadoRegresion($pago);
    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => Http::response(detallePagoPedidoRegresion($pago, '12345', 'refunded')),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacion('12345'))->toBe('procesado');

    $devolucion = Devolucion::query()->with(['reembolsos', 'detalles'])->sole();

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and(existenciaRegresion($producto))->toBe(3.0)
        ->and($devolucion->usuario_id)->toBeNull()
        ->and($devolucion->detalles->sole()->reingresa_inventario)->toBeFalse()
        ->and($devolucion->reembolsos->sole()->metodo)->toBe('mercado_pago')
        ->and(Venta::query()->sole()->estado)->toBe(VentaService::ESTADO_DEVUELTA);

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'pedido_reembolso_entregado_por_conciliar',
        'entidad' => 'pedido',
        'entidad_id' => $pedido->id,
    ]);
});

it('revalida el pedido tras la llamada de reembolso si se entregó mientras tanto', function (): void {
    ['pedido' => $pedido, 'producto' => $producto] = pedidoPagadoRegresion(Pedido::ESTADO_LISTO_PARA_RECOGER);
    $administrador = UserFactory::new()->administrador()->create();

    Http::fake([
        'api.mercadopago.com/v1/orders/*/refund' => function () use ($pedido) {
            Pedido::query()->whereKey($pedido->id)->update([
                'estado' => Pedido::ESTADO_ENTREGADO,
                'entregado_at' => now(),
            ]);

            return Http::response(respuestaReembolsoOrdenRegresion(), 201);
        },
    ]);

    app(PedidoService::class)->reembolsar($pedido->id, $administrador);

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO)
        ->and(existenciaRegresion($producto))->toBe(3.0)
        ->and(Devolucion::query()->sole()->detalles()->sole()->reingresa_inventario)->toBeFalse();

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'pedido_reembolso_entregado_por_conciliar',
        'entidad_id' => $pedido->id,
        'user_id' => $administrador->id,
    ]);
});

it('impide preparar o entregar un pedido cuyo pago ya no está aprobado', function (string $estadoPago, string $estadoPedido, string $ruta): void {
    ['pedido' => $pedido, 'pago' => $pago] = pedidoPagadoRegresion($estadoPedido);
    $pago->forceFill(['estado_mp' => $estadoPago])->save();
    $recepcionista = UserFactory::new()->recepcionista()->create();

    $this->actingAs($recepcionista)
        ->from(route('portal.pedidos.show', $pedido))
        ->patch(route($ruta, $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasErrors('pedido');

    expect($pedido->fresh()->estado)->toBe($estadoPedido);
})->with([
    'entrega con contracargo' => ['charged_back', Pedido::ESTADO_LISTO_PARA_RECOGER, 'portal.pedidos.entregar'],
    'entrega reembolsada' => ['refunded', Pedido::ESTADO_LISTO_PARA_RECOGER, 'portal.pedidos.entregar'],
    'preparación con contracargo' => ['charged_back', Pedido::ESTADO_PAGADO, 'portal.pedidos.listo'],
]);

it('entrega un pedido listo cuyo pago sigue aprobado', function (): void {
    ['pedido' => $pedido] = pedidoPagadoRegresion(Pedido::ESTADO_LISTO_PARA_RECOGER);

    app(PedidoService::class)->entregar($pedido->id, UserFactory::new()->recepcionista()->create());

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_ENTREGADO);
});

it('procesa un contracargo de pedido sin error, lo audita y bloquea la entrega', function (): void {
    ['pedido' => $pedido, 'pago' => $pago, 'producto' => $producto] = pedidoPagadoRegresion(Pedido::ESTADO_LISTO_PARA_RECOGER);

    comoPagoHeredadoRegresion($pago);
    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => Http::response(detallePagoPedidoRegresion($pago, '12345', 'charged_back')),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacion('12345'))->toBe('procesado')
        ->and($pago->fresh()->estado_mp)->toBe('charged_back')
        ->and($pago->fresh()->dominio_procesado_at)->not->toBeNull()
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_LISTO_PARA_RECOGER)
        ->and(existenciaRegresion($producto))->toBe(3.0);

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'pedido_contracargo',
        'entidad' => 'pedido',
        'entidad_id' => $pedido->id,
    ]);

    expect(fn () => app(PedidoService::class)->entregar($pedido->id, UserFactory::new()->recepcionista()->create()))
        ->toThrow(ValidationException::class);
});

it('rechaza con un mensaje claro el reembolso de un pedido sin pago aprobado', function (): void {
    ['pedido' => $pedido, 'pago' => $pago] = pedidoPagadoRegresion();
    $pago->forceFill(['estado_mp' => 'charged_back'])->save();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.pedidos.show', $pedido))
        ->patch(route('portal.pedidos.reembolsar', $pedido))
        ->assertRedirect(route('portal.pedidos.show', $pedido))
        ->assertSessionHasErrors('pedido');

    expect($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/refund'));
});

it('permite un solo pedido pendiente de pago vigente por cuenta', function (): void {
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(5)->create(['publicado_tienda' => true]);
    $servicio = app(PedidoService::class);
    $servicio->crear($cuenta, [$producto->id => '1']);

    expect(fn () => $servicio->crear($cuenta, [$producto->id => '1']))
        ->toThrow(ValidationException::class, 'Ya tienes un pedido pendiente de pago');
    expect(Pedido::query()->where('user_id', $cuenta->id)->count())->toBe(1);

    $servicio->crear(UserFactory::new()->propietario()->create(), [$producto->id => '1']);

    $this->travel(31)->minutes();
    $servicio->crear($cuenta, [$producto->id => '1']);

    expect(Pedido::query()->where('user_id', $cuenta->id)->where('estado', Pedido::ESTADO_PENDIENTE_PAGO)->count())->toBe(1)
        ->and(Pedido::query()->where('user_id', $cuenta->id)->count())->toBe(2);
});

it('audita una sola vez un cobro duplicado aprobado sobre un pedido ya pagado sin cambiar el pedido', function (): void {
    ['pedido' => $pedido, 'pago' => $pago] = pedidoPagadoRegresion();
    comoPagoHeredadoRegresion($pago);
    Http::fake([
        'api.mercadopago.com/v1/payments/999' => Http::response(detallePagoPedidoRegresion($pago, '999', 'approved')),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->procesarNotificacion('999'))->toBe(PagoEnLineaService::RESULTADO_PAGO_ID_DISTINTO)
        ->and($servicio->procesarNotificacion('999'))->toBe(PagoEnLineaService::RESULTADO_PAGO_ID_DISTINTO);

    $auditoria = Auditoria::query()->where('accion', PagoEnLineaService::AUDITORIA_PAGO_DUPLICADO)->sole();

    expect($auditoria->user_id)->toBeNull()
        ->and($auditoria->entidad)->toBe('pago_en_linea')
        ->and($auditoria->entidad_id)->toBe($pago->id)
        ->and($auditoria->datos_nuevos)->toBe([
            'pago_en_linea_id' => $pago->id,
            'pagable_type' => $pago->pagable_type,
            'pagable_id' => $pedido->id,
            'mp_payment_id' => '12345',
            'mp_payment_id_duplicado' => '999',
            'monto' => '160.00',
        ])
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_PAGADO)
        ->and($pago->fresh()->mp_payment_id)->toBe('12345')
        ->and($pago->fresh()->estado_mp)->toBe('approved')
        ->and(Venta::query()->count())->toBe(1);
    Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/refund'));
});

it('audita por separado cada cobro duplicado distinto y no audita intentos no aprobados', function (): void {
    ['pago' => $pago] = pedidoPagadoRegresion();
    comoPagoHeredadoRegresion($pago);
    Http::fake([
        'api.mercadopago.com/v1/payments/888' => Http::response(detallePagoPedidoRegresion($pago, '888', 'approved')),
        'api.mercadopago.com/v1/payments/999' => Http::response(detallePagoPedidoRegresion($pago, '999', 'approved')),
        'api.mercadopago.com/v1/payments/777' => Http::response(detallePagoPedidoRegresion($pago, '777', 'rejected')),
    ]);
    $servicio = app(PagoEnLineaService::class);

    $servicio->procesarNotificacion('888');
    $servicio->procesarNotificacion('999');
    $servicio->procesarNotificacion('777');

    expect(Auditoria::query()
        ->where('accion', PagoEnLineaService::AUDITORIA_PAGO_DUPLICADO)
        ->get()
        ->map(fn (Auditoria $auditoria): string => $auditoria->datos_nuevos['mp_payment_id_duplicado'])
        ->sort()
        ->values()
        ->all())->toBe(['888', '999']);
});

it('relee el pago bloqueado al marcar el reembolso de un pedido sin existencias', function (): void {
    Http::fake([
        'api.mercadopago.com/v1/orders/*/refund' => Http::response(respuestaReembolsoOrdenRegresion(), 201),
    ]);
    $cuenta = UserFactory::new()->propietario()->create();
    $producto = ProductoFactory::new()->conStock(1)->create(['precio_venta' => '80.00', 'publicado_tienda' => true]);
    $pedido = app(PedidoService::class)->crear($cuenta, [$producto->id => '1']);
    $pago = $pedido->pagoEnLinea;
    $pago->forceFill(['mp_payment_id' => '12345', 'estado_mp' => 'approved'])->save();
    $producto->lotes()->sole()->update(['cantidad_disponible' => 0, 'estado' => 'agotado']);
    $pagoObsoleto = $pago->fresh();
    $reembolsoConcurrente = Carbon::parse('2026-12-10 11:30:00');
    PagoEnLinea::query()->whereKey($pago->id)->update(['reembolsado_at' => $reembolsoConcurrente]);

    app(PedidoPagoProcessor::class)->aprobado($pagoObsoleto);

    expect($pago->fresh()->estado_mp)->toBe('refunded')
        ->and($pago->fresh()->reembolsado_at->equalTo($reembolsoConcurrente))->toBeTrue()
        ->and($pedido->fresh()->estado)->toBe(Pedido::ESTADO_REEMBOLSADO);
});
