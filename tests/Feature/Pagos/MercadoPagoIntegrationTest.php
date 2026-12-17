<?php

use App\Models\PagoEnLinea;
use App\Models\Propietario;
use App\Services\Pagos\MercadoPagoClient;
use App\Services\Pagos\PagoEnLineaService;
use App\Services\Pagos\ProcesadorPagoEnLinea;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function habilitarMercadoPagoParaPruebas(): void
{
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);

    Http::preventStrayRequests();
}

function firmaMercadoPagoParaPruebas(string $dataId, string $requestId, ?int $timestamp = null): string
{
    $timestamp ??= now()->timestamp;
    $manifiesto = "id:{$dataId};request-id:{$requestId};ts:{$timestamp};";
    $firma = hash_hmac('sha256', $manifiesto, 'test-webhook-secret');

    return "ts={$timestamp},v1={$firma}";
}

function registrarProcesadorPagoDePrueba(): object
{
    $procesador = new class implements ProcesadorPagoEnLinea
    {
        public int $aprobaciones = 0;

        public int $rechazos = 0;

        public int $reembolsos = 0;

        public int $contracargos = 0;

        public function tipoPagable(): string
        {
            return 'App\\Models\\Pedido';
        }

        public function aprobado(PagoEnLinea $pago): void
        {
            $this->aprobaciones++;
        }

        public function rechazado(PagoEnLinea $pago): void
        {
            $this->rechazos++;
        }

        public function reembolsado(PagoEnLinea $pago): void
        {
            $this->reembolsos++;
        }

        public function contracargo(PagoEnLinea $pago): void
        {
            $this->contracargos++;
        }
    };

    app()->instance(
        PagoEnLineaService::class,
        new PagoEnLineaService(app(MercadoPagoClient::class), [$procesador]),
    );

    return $procesador;
}

function detallePagoMercadoPago(PagoEnLinea $pago, string $estado = 'approved', int|float|string $monto = 125.00): array
{
    return [
        'id' => 12345,
        'status' => $estado,
        'status_detail' => 'accredited',
        'payment_method_id' => 'visa',
        'payment_type_id' => 'credit_card',
        'currency_id' => 'MXN',
        'transaction_amount' => $monto,
        'external_reference' => $pago->external_reference,
        'date_approved' => '2026-12-09T22:00:00.000-04:00',
        'payer' => ['email' => 'dato-privado@example.com'],
        'card' => ['last_four_digits' => '1234'],
    ];
}

/**
 * Orden de Checkout Pro tal como la devolvería `GET /v1/orders/{id}`.
 *
 * @param  list<array<string, mixed>>  $pagos
 * @return array<string, mixed>
 */
function ordenMercadoPago(PagoEnLinea $pago, array $pagos, string $estado = 'processed', string $id = 'ORD01ABC'): array
{
    return [
        'id' => $id,
        'type' => 'online',
        'processing_mode' => 'manual',
        'status' => $estado,
        'status_detail' => 'accredited',
        'external_reference' => $pago->external_reference,
        'currency' => 'MXN',
        'total_amount' => '125.00',
        'total_paid_amount' => '125.00',
        'payer' => ['email' => 'dato-privado@example.com'],
        'transactions' => ['payments' => $pagos],
    ];
}

/**
 * Pago dentro de `transactions.payments[]` de una orden.
 *
 * @return array<string, mixed>
 */
function pagoDeOrdenMercadoPago(string $id, string $estado, string $monto = '125.00'): array
{
    return [
        'id' => $id,
        'amount' => $monto,
        'paid_amount' => $monto,
        'status' => $estado,
        'status_detail' => $estado === 'processed' ? 'accredited' : 'rejected_by_issuer',
        'payment_method' => ['id' => 'visa', 'type' => 'credit_card', 'token' => 'dato-privado'],
    ];
}

it('crea una orden idempotente y persiste solo su URL de Checkout', function (): void {
    habilitarMercadoPagoParaPruebas();
    $propietario = PropietarioFactory::new()->create();
    $pago = app(PagoEnLineaService::class)->registrarPago($propietario, 12500);

    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01ABC',
            'status' => 'created',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC',
            'client_token' => 'dato-privado',
        ], 201),
    ]);

    $servicio = app(PagoEnLineaService::class);
    $pagoActualizado = $servicio->crearOrden($pago, [
        'items' => [['title' => 'Servicio', 'quantity' => 1, 'unit_price' => '125.00']],
        'external_reference' => 'referencia-no-confiable',
        'total_amount' => '1.00',
    ]);
    $servicio->crearOrden($pagoActualizado, ['items' => []]);

    Http::assertSentCount(1);
    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders'
        && $request->method() === 'POST'
        && $request->hasHeader('Authorization', 'Bearer test-access-token')
        && $request->hasHeader('X-Idempotency-Key', $pago->idempotency_key)
        && $request->data()['type'] === 'online'
        && $request->data()['processing_mode'] === 'manual'
        && $request->data()['total_amount'] === '125.00'
        && $request->data()['external_reference'] === $pago->external_reference);

    expect($pagoActualizado->mp_order_id)->toBe('ORD01ABC')
        ->and($pagoActualizado->preference_id)->toBeNull()
        ->and($pagoActualizado->payload_resumen)->toBe([
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC',
        ])
        ->and($pagoActualizado->urlCheckout())->toBe('https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC');
});

it('no solicita la orden si los conceptos no suman el importe del pago', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = app(PagoEnLineaService::class)->registrarPago(PropietarioFactory::new()->create(), 12500);
    Http::fake();

    expect(fn () => app(PagoEnLineaService::class)->crearOrden($pago, [
        'items' => [['title' => 'Servicio', 'quantity' => 1, 'unit_price' => '100.00']],
    ]))->toThrow(LogicException::class);

    Http::assertNothingSent();
    expect($pago->fresh()->mp_order_id)->toBeNull();
});

it('rechaza una URL de Checkout fuera de los dominios de Mercado Pago', function (string $url): void {
    habilitarMercadoPagoParaPruebas();
    $pago = app(PagoEnLineaService::class)->registrarPago(PropietarioFactory::new()->create(), 12500);
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response(['id' => 'ORD01ABC', 'checkout_url' => $url], 201),
    ]);

    expect(fn () => app(PagoEnLineaService::class)->crearOrden($pago, [
        'items' => [['title' => 'Servicio', 'quantity' => 1, 'unit_price' => '125.00']],
    ]))->toThrow(UnexpectedValueException::class);

    expect($pago->fresh()->mp_order_id)->toBeNull();
})->with([
    'otro dominio' => 'https://mercadopago.com.mx.example.com/checkout?order_id=ORD01ABC',
    'sin HTTPS' => 'http://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC',
]);

it('procesa un aviso de orden firmado consultando la orden y aprueba una sola vez', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['monto' => 12500, 'mp_order_id' => 'ORD01ABC']);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01ABC', 'processed'),
        ])),
    ]);

    $payload = ['type' => 'order', 'action' => 'order.processed', 'data' => ['id' => 'ORD01ABC']];

    foreach (['aviso-orden-1', 'aviso-orden-2'] as $requestId) {
        $this->postJson(route('webhooks.mercado-pago').'?data.id=ORD01ABC&type=order', $payload, [
            'x-signature' => firmaMercadoPagoParaPruebas('ord01abc', $requestId),
            'x-request-id' => $requestId,
        ])->assertOk();
    }

    $pagoActualizado = $pago->fresh();

    expect($pagoActualizado->estado_mp)->toBe('approved')
        ->and($pagoActualizado->mp_payment_id)->toBe('PAY01ABC')
        ->and($pagoActualizado->aprobado_at)->not->toBeNull()
        ->and($pagoActualizado->payload_resumen)->toMatchArray([
            'id' => 'PAY01ABC',
            'status' => 'approved',
            'payment_type_id' => 'credit_card',
        ])
        ->and(json_encode($pagoActualizado->payload_resumen))->not->toContain('dato-privado')
        ->and($procesador->aprobaciones)->toBe(1);

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders/ORD01ABC');
    $this->assertDatabaseHas('webhooks_mercado_pago', ['request_id' => 'aviso-orden-1', 'tipo' => 'order', 'resultado' => 'procesado']);
    $this->assertDatabaseHas('webhooks_mercado_pago', ['request_id' => 'aviso-orden-2', 'resultado' => PagoEnLineaService::RESULTADO_SIN_CAMBIOS]);
});

it('rechaza con 401 un aviso de orden firmado con el identificador en mayúsculas', function (): void {
    habilitarMercadoPagoParaPruebas();

    $this->postJson(route('webhooks.mercado-pago'), ['type' => 'order', 'data' => ['id' => 'ORD01ABC']], [
        'x-signature' => firmaMercadoPagoParaPruebas('ORD01ABC', 'aviso-mayusculas'),
        'x-request-id' => 'aviso-mayusculas',
    ])->assertUnauthorized();

    Http::assertNothingSent();
});

it('vincula la orden y aplica solo el intento cobrado sin liberar antes el rechazado de la misma orden', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['monto' => 12500]);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01APROBADO', 'processed'),
            pagoDeOrdenMercadoPago('PAY01RECHAZADO', 'failed'),
        ])),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01ABC'))->toBe('procesado');

    expect($pago->fresh()->mp_order_id)->toBe('ORD01ABC')
        ->and($pago->fresh()->mp_payment_id)->toBe('PAY01APROBADO')
        ->and($pago->fresh()->estado_mp)->toBe('approved')
        ->and($procesador->rechazos)->toBe(0)
        ->and($procesador->aprobaciones)->toBe(1);
});

it('ignora el aviso payment de un cobro hecho por orden y no lo audita como duplicado', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['monto' => 12500, 'mp_order_id' => 'ORD01ABC']);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => Http::response(detallePagoMercadoPago($pago)),
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01ABC', 'processed'),
        ])),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->procesarNotificacion('12345'))->toBe(PagoEnLineaService::RESULTADO_PAGO_DE_ORDEN_IGNORADO)
        ->and($servicio->procesarNotificacionOrden('ORD01ABC'))->toBe('procesado')
        ->and($pago->fresh()->mp_payment_id)->toBe('PAY01ABC')
        ->and($procesador->aprobaciones)->toBe(1);

    $this->assertDatabaseMissing('auditoria', ['accion' => PagoEnLineaService::AUDITORIA_PAGO_DUPLICADO]);
});

it('no fija el identificador de un aviso payment en un pago de orden sin vincular y lo aplica con el aviso order', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = app(PagoEnLineaService::class)->registrarPago(PropietarioFactory::new()->create(), 12500);
    $pago->forceFill(['pagable_type' => 'App\\Models\\Pedido'])->save();
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => Http::response(detallePagoMercadoPago($pago)),
        'api.mercadopago.com/v1/orders/ORD01ABC/refund' => Http::response([
            'id' => 'ORD01ABC',
            'status' => 'refunded',
            'transactions' => ['refunds' => [['id' => 'REF01', 'status' => 'processed']]],
        ], 201),
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01ABC', 'processed'),
        ])),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->procesarNotificacion('12345'))->toBe(PagoEnLineaService::RESULTADO_PAGO_DE_ORDEN_IGNORADO)
        ->and($pago->fresh()->mp_payment_id)->toBeNull()
        ->and($servicio->procesarNotificacionOrden('ORD01ABC'))->toBe('procesado');

    $pagoActualizado = $pago->fresh();

    expect($pagoActualizado->mp_order_id)->toBe('ORD01ABC')
        ->and($pagoActualizado->mp_payment_id)->toBe('PAY01ABC')
        ->and($pagoActualizado->estado_mp)->toBe('approved')
        ->and($procesador->aprobaciones)->toBe(1)
        ->and($servicio->reembolsar($pagoActualizado, 2550, 'clave-parcial')['transactions']['refunds'][0]['id'])->toBe('REF01');

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders/ORD01ABC/refund'
        && $request->data() === ['transactions' => [['id' => 'PAY01ABC', 'amount' => '25.50']]]);
    $this->assertDatabaseMissing('auditoria', ['accion' => PagoEnLineaService::AUDITORIA_PAGO_DUPLICADO]);
});

it('recupera la URL de Checkout de una orden vinculada por un aviso antes de guardarla', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = app(PagoEnLineaService::class)->registrarPago(PropietarioFactory::new()->create(), 12500);
    $pago->forceFill(['mp_order_id' => 'ORD01ABC'])->save();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response([
            'id' => 'ORD01ABC',
            'status' => 'created',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC',
        ]),
    ]);

    $pagoActualizado = app(PagoEnLineaService::class)->crearOrden($pago, [
        'items' => [['title' => 'Servicio', 'quantity' => 1, 'unit_price' => '125.00']],
    ]);

    expect($pagoActualizado->urlCheckout())->toBe('https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01ABC');
    Http::assertNotSent(fn (ClientRequest $request): bool => $request->method() === 'POST');
});

it('no marca como procesado un aviso ignorado para no descartar el legítimo con el mismo request-id', function (): void {
    habilitarMercadoPagoParaPruebas();

    $this->postJson(route('webhooks.mercado-pago'), ['type' => 'merchant_order', 'data' => ['id' => '12345']], [
        'x-signature' => firmaMercadoPagoParaPruebas('12345', 'aviso-reutilizado'),
        'x-request-id' => 'aviso-reutilizado',
    ])->assertOk();

    $this->assertDatabaseHas('webhooks_mercado_pago', [
        'request_id' => 'aviso-reutilizado',
        'resultado' => 'evento_ignorado',
        'procesado_at' => null,
    ]);
});

it('traduce el reembolso y el contracargo de una orden a los estados locales', function (string $estadoOrden, string $estadoPago, string $estadoLocal, string $contador): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create([
        'monto' => 12500,
        'mp_order_id' => 'ORD01ABC',
        'mp_payment_id' => 'PAY01ABC',
        'estado_mp' => 'approved',
        'aprobado_at' => now(),
        'dominio_procesado_at' => now(),
    ]);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01ABC', $estadoPago),
        ], $estadoOrden)),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01ABC'))->toBe('procesado')
        ->and($pago->fresh()->estado_mp)->toBe($estadoLocal)
        ->and($procesador->{$contador})->toBe(1);
})->with([
    'reembolso con el pago reembolsado' => ['refunded', 'refunded', 'refunded', 'reembolsos'],
    'reembolso registrado solo en la orden' => ['refunded', 'processed', 'refunded', 'reembolsos'],
    'contracargo' => ['charged_back', 'charged_back', 'charged_back', 'contracargos'],
]);

it('no aplica una orden distinta de la registrada para el pago local', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['monto' => 12500, 'mp_order_id' => 'ORD01PROPIA']);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01AJENA' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01AJENO', 'processed'),
        ], id: 'ORD01AJENA')),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01AJENA'))->toBe(PagoEnLineaService::RESULTADO_ORDEN_DISTINTA)
        ->and($pago->fresh()->estado_mp)->toBe('pending')
        ->and($pago->fresh()->mp_payment_id)->toBeNull()
        ->and($procesador->aprobaciones)->toBe(0);
});

it('no modifica el pago si el importe de la orden no coincide', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['monto' => 12500]);
    $procesador = registrarProcesadorPagoDePrueba();

    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC' => Http::response(ordenMercadoPago($pago, [
            pagoDeOrdenMercadoPago('PAY01ABC', 'processed', '1.00'),
        ])),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacionOrden('ORD01ABC'))->toBe(PagoEnLineaService::RESULTADO_IMPORTE_MONEDA_INVALIDOS)
        ->and($pago->fresh()->estado_mp)->toBe('pending')
        ->and($procesador->aprobaciones)->toBe(0);
});

it('reembolsa por la orden: total sin cuerpo y parcial con el pago y el monto en texto', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['mp_order_id' => 'ORD01ABC', 'mp_payment_id' => 'PAY01ABC']);
    Http::fake([
        'api.mercadopago.com/v1/orders/ORD01ABC/refund' => Http::sequence()
            ->push(['id' => 'ORD01ABC', 'status' => 'refunded', 'transactions' => ['refunds' => [['id' => 'REF01', 'status' => 'processed']]]], 201)
            ->push(['id' => 'ORD01ABC', 'status' => 'processed', 'status_detail' => 'partially_refunded', 'transactions' => ['refunds' => [['id' => 'REF02', 'amount' => '25.50', 'status' => 'processed']]]], 201)
            ->push(['id' => 'ORD01ABC', 'status' => 'processed', 'transactions' => ['refunds' => [
                ['id' => 'REF02', 'amount' => '25.50', 'status' => 'processed'],
                ['id' => 'REF03', 'amount' => '1.00', 'status' => 'in_process'],
            ]]], 201),
    ]);
    $servicio = app(PagoEnLineaService::class);

    expect($servicio->reembolsar($pago, null, 'clave-total')['status'])->toBe(MercadoPagoClient::REEMBOLSO_ACREDITADO)
        ->and($servicio->reembolsar($pago, 2550, 'clave-parcial')['status'])->toBe(MercadoPagoClient::REEMBOLSO_ACREDITADO)
        ->and($servicio->reembolsar($pago, 100, 'clave-pendiente')['status'])->toBe(MercadoPagoClient::REEMBOLSO_PENDIENTE);

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders/ORD01ABC/refund'
        && $request->hasHeader('X-Idempotency-Key', 'clave-total')
        && $request->body() === '');
    Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('X-Idempotency-Key', 'clave-parcial')
        && $request->data() === ['transactions' => [['id' => 'PAY01ABC', 'amount' => '25.50']]]);
});

it('rechaza firmas inválidas o vencidas con 401 sin consultar ni guardar el evento', function (string $variante): void {
    habilitarMercadoPagoParaPruebas();
    $requestId = 'solicitud-'.$variante;
    $dataId = '12345';

    $firma = match ($variante) {
        'ausente' => '',
        'incorrecta' => 'ts='.now()->timestamp.',v1='.str_repeat('0', 64),
        'vencida' => firmaMercadoPagoParaPruebas($dataId, $requestId, now()->subSeconds(301)->timestamp),
    };

    $respuesta = $this->postJson(route('webhooks.mercado-pago'), [
        'type' => 'payment',
        'data' => ['id' => $dataId],
    ], [
        'x-signature' => $firma,
        'x-request-id' => $requestId,
    ]);

    $respuesta->assertUnauthorized();
    $this->assertDatabaseCount('webhooks_mercado_pago', 0);
    Http::assertNothingSent();
})->with([
    'ausente' => 'ausente',
    'incorrecta' => 'incorrecta',
    'vencida' => 'vencida',
]);

it('confirma el estado consultando Mercado Pago y procesa una aprobación una sola vez', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->heredadoDePreferences()->create(['monto' => 12500]);
    $procesador = registrarProcesadorPagoDePrueba();
    $aprobado = detallePagoMercadoPago($pago);
    $pendienteObsoleto = detallePagoMercadoPago($pago, 'pending');
    $consultas = 0;

    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => function (ClientRequest $request) use (&$consultas, $aprobado, $pendienteObsoleto) {
            $consultas++;

            return Http::response($consultas === 1 ? $aprobado : $pendienteObsoleto);
        },
    ]);

    $requestId = 'solicitud-aprobada';
    $payload = ['type' => 'payment', 'data' => ['id' => '12345']];
    $headers = [
        'x-signature' => firmaMercadoPagoParaPruebas('12345', $requestId),
        'x-request-id' => $requestId,
    ];

    $this->postJson(route('webhooks.mercado-pago'), $payload, $headers)->assertOk();
    $this->postJson(route('webhooks.mercado-pago'), $payload, $headers)->assertOk();

    $requestIdObsoleto = 'solicitud-obsoleta';
    $this->postJson(route('webhooks.mercado-pago'), $payload, [
        'x-signature' => firmaMercadoPagoParaPruebas('12345', $requestIdObsoleto),
        'x-request-id' => $requestIdObsoleto,
    ])->assertOk();

    $pagoActualizado = $pago->fresh();

    expect($pagoActualizado->estado_mp)->toBe('approved')
        ->and($pagoActualizado->mp_payment_id)->toBe('12345')
        ->and($pagoActualizado->monto)->toBe(12500)
        ->and($pagoActualizado->aprobado_at)->not->toBeNull()
        ->and($pagoActualizado->payload_resumen)->toMatchArray([
            'id' => 12345,
            'status' => 'approved',
            'transaction_amount' => 125.00,
        ])
        ->and($pagoActualizado->payload_resumen)->not->toHaveKey('payer')
        ->and($pagoActualizado->payload_resumen)->not->toHaveKey('card')
        ->and($procesador->aprobaciones)->toBe(1)
        ->and($consultas)->toBe(2);

    $this->assertDatabaseHas('webhooks_mercado_pago', [
        'request_id' => $requestId,
        'resultado' => 'procesado',
    ]);

    $this->assertDatabaseHas('webhooks_mercado_pago', [
        'request_id' => $requestIdObsoleto,
        'resultado' => PagoEnLineaService::RESULTADO_TRANSICION_IGNORADA,
    ]);
});

it('registra y confirma con 200 un identificador de pago desconocido', function (): void {
    habilitarMercadoPagoParaPruebas();
    Http::fake([
        'api.mercadopago.com/v1/payments/99999' => Http::response(['message' => 'not found'], 404),
    ]);

    $requestId = 'solicitud-desconocida';
    $respuesta = $this->postJson(route('webhooks.mercado-pago'), [
        'type' => 'payment',
        'data' => ['id' => '99999'],
    ], [
        'x-signature' => firmaMercadoPagoParaPruebas('99999', $requestId),
        'x-request-id' => $requestId,
    ]);

    $respuesta->assertOk()->assertJson(['recibido' => true]);
    $this->assertDatabaseHas('webhooks_mercado_pago', [
        'request_id' => $requestId,
        'firma_valida' => true,
        'resultado' => PagoEnLineaService::RESULTADO_DESCONOCIDO,
    ]);
});

it('no modifica ni procesa pagos cuyo importe o moneda no coinciden', function (string $datoDistinto): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->heredadoDePreferences()->create(['monto' => 12500, 'moneda' => 'MXN']);
    $procesador = registrarProcesadorPagoDePrueba();
    $detalle = detallePagoMercadoPago($pago, monto: $datoDistinto === 'monto' ? 126.00 : 125.00);

    if ($datoDistinto === 'moneda') {
        $detalle['currency_id'] = 'USD';
    }

    Http::fake([
        'api.mercadopago.com/v1/payments/12345' => Http::response($detalle),
    ]);

    $requestId = 'solicitud-'.$datoDistinto.'-distinto';
    $respuesta = $this->postJson(route('webhooks.mercado-pago'), [
        'type' => 'payment',
        'data' => ['id' => '12345'],
    ], [
        'x-signature' => firmaMercadoPagoParaPruebas('12345', $requestId),
        'x-request-id' => $requestId,
    ]);

    $respuesta->assertOk();
    expect($pago->fresh()->estado_mp)->toBe('pending')
        ->and($pago->fresh()->mp_payment_id)->toBeNull()
        ->and($procesador->aprobaciones)->toBe(0);

    $this->assertDatabaseHas('webhooks_mercado_pago', [
        'request_id' => $requestId,
        'resultado' => PagoEnLineaService::RESULTADO_IMPORTE_MONEDA_INVALIDOS,
    ]);
})->with([
    'importe distinto' => 'monto',
    'moneda distinta' => 'moneda',
]);

it('envía reembolsos parciales heredados de Preferences con monto decimal e idempotencia', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->heredadoDePreferences()->create(['mp_payment_id' => '12345']);
    Http::fake([
        'api.mercadopago.com/v1/payments/12345/refunds' => Http::response(['id' => 'reembolso-123', 'status' => 'approved']),
    ]);

    $respuesta = app(PagoEnLineaService::class)->reembolsar($pago, 2550, 'clave-reembolso-123');

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/payments/12345/refunds'
        && $request->hasHeader('Authorization', 'Bearer test-access-token')
        && $request->hasHeader('X-Idempotency-Key', 'clave-reembolso-123')
        && $request->data()['amount'] === 25.5);

    expect($respuesta['id'])->toBe('reembolso-123')
        ->and($respuesta['status'])->toBe(MercadoPagoClient::REEMBOLSO_ACREDITADO);
});

it('responde 503 si se intenta registrar un pago sin credenciales', function (): void {
    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);
    Http::preventStrayRequests();

    expect(fn () => app(PagoEnLineaService::class)->registrarPago(new Propietario, 12500))
        ->toThrow(HttpException::class, 'Pagos en línea no disponibles.');

    Http::assertNothingSent();
});

it('limita el webhook a 120 solicitudes por minuto y por IP', function (): void {
    habilitarMercadoPagoParaPruebas();
    $respuesta = null;

    for ($i = 1; $i <= 121; $i++) {
        $respuesta = $this->postJson(route('webhooks.mercado-pago'), [
            'type' => 'payment',
            'data' => ['id' => '12345'],
        ], [
            'x-signature' => 'firma-invalida',
            'x-request-id' => 'solicitud-'.$i,
        ]);
    }

    $respuesta->assertTooManyRequests();
    Http::assertNothingSent();
});
