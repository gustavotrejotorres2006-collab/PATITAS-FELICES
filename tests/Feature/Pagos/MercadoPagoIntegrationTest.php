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

it('crea una preferencia idempotente y persiste solo sus URL de Checkout', function (): void {
    habilitarMercadoPagoParaPruebas();
    $propietario = PropietarioFactory::new()->create();
    $pago = app(PagoEnLineaService::class)->registrarPago($propietario, 12500);

    Http::fake([
        'api.mercadopago.com/checkout/preferences' => Http::response([
            'id' => 'preferencia-123',
            'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=preferencia-123',
            'sandbox_init_point' => 'https://sandbox.mercadopago.com.mx/checkout/v1/redirect?pref_id=preferencia-123',
            'payer' => ['email' => 'dato-privado@example.com'],
        ], 201),
    ]);

    $pagoActualizado = app(PagoEnLineaService::class)->crearPreferencia($pago, [
        'items' => [['title' => 'Servicio', 'quantity' => 1, 'unit_price' => 125.00]],
        'external_reference' => 'referencia-no-confiable',
    ]);

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/checkout/preferences'
        && $request->hasHeader('Authorization', 'Bearer test-access-token')
        && $request->hasHeader('X-Idempotency-Key', $pago->idempotency_key)
        && $request->data()['external_reference'] === $pago->external_reference);

    expect($pagoActualizado->preference_id)->toBe('preferencia-123')
        ->and($pagoActualizado->payload_resumen)->toBe([
            'init_point' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?pref_id=preferencia-123',
            'sandbox_init_point' => 'https://sandbox.mercadopago.com.mx/checkout/v1/redirect?pref_id=preferencia-123',
        ]);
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
    $pago = PagoEnLinea::factory()->create(['monto' => 12500]);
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
    $pago = PagoEnLinea::factory()->create(['monto' => 12500, 'moneda' => 'MXN']);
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

it('envía reembolsos parciales con monto decimal e idempotencia', function (): void {
    habilitarMercadoPagoParaPruebas();
    $pago = PagoEnLinea::factory()->create(['mp_payment_id' => '12345']);
    Http::fake([
        'api.mercadopago.com/v1/payments/12345/refunds' => Http::response(['id' => 'reembolso-123']),
    ]);

    $respuesta = app(PagoEnLineaService::class)->reembolsar($pago, 2550, 'clave-reembolso-123');

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/payments/12345/refunds'
        && $request->hasHeader('Authorization', 'Bearer test-access-token')
        && $request->hasHeader('X-Idempotency-Key', 'clave-reembolso-123')
        && $request->data()['amount'] === 25.5);

    expect($respuesta['id'])->toBe('reembolso-123');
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
