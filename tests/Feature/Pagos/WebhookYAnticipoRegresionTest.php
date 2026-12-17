<?php

use App\Models\AnticipoCita;
use App\Models\PagoEnLinea;
use App\Services\Pagos\AnticipoCitaPagoProcessor;
use App\Services\Pagos\PagoEnLineaService;
use Database\Factories\AnticipoCitaFactory;
use Database\Factories\PagoEnLineaFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
    Http::preventStrayRequests();
});

function firmaWebhookRegresion(string $dataId, string $requestId, string $ts): string
{
    $firma = hash_hmac('sha256', "id:{$dataId};request-id:{$requestId};ts:{$ts};", 'test-webhook-secret');

    return "ts={$ts},v1={$firma}";
}

/**
 * Crea un anticipo con su pago aprobado en Mercado Pago.
 *
 * @param  array<string, mixed>  $atributos
 * @return array{anticipo: AnticipoCita, pago: PagoEnLinea}
 */
function anticipoPagadoRegresion(array $atributos = []): array
{
    $anticipo = AnticipoCitaFactory::new()->create(['estado' => 'pagado', ...$atributos]);
    $pago = PagoEnLineaFactory::new()->heredadoDePreferences()->create([
        'pagable_type' => $anticipo->getMorphClass(),
        'pagable_id' => $anticipo->id,
        'monto' => 10000,
        'mp_payment_id' => '777',
        'estado_mp' => 'approved',
        'dominio_procesado_at' => now(),
    ]);

    return ['anticipo' => $anticipo, 'pago' => $pago];
}

function notificarAnticipoRegresion(PagoEnLinea $pago, string $estado): string
{
    Http::fake([
        'api.mercadopago.com/v1/payments/777' => Http::response([
            'id' => '777',
            'status' => $estado,
            'currency_id' => 'MXN',
            'transaction_amount' => 100.00,
            'external_reference' => $pago->external_reference,
        ]),
    ]);

    return app(PagoEnLineaService::class)->procesarNotificacion('777');
}

it('acepta el ts de la firma en segundos o en milisegundos', function (string $unidad): void {
    $requestId = 'solicitud-ts-'.$unidad;
    $ts = $unidad === 'milisegundos' ? (string) now()->getTimestampMs() : (string) now()->timestamp;

    $this->postJson(route('webhooks.mercado-pago'), ['type' => 'merchant_order', 'data' => ['id' => '55']], [
        'x-signature' => firmaWebhookRegresion('55', $requestId, $ts),
        'x-request-id' => $requestId,
    ])->assertOk();

    $this->assertDatabaseHas('webhooks_mercado_pago', ['request_id' => $requestId, 'resultado' => 'evento_ignorado']);
})->with(['segundos', 'milisegundos']);

it('rechaza un ts en milisegundos fuera de la tolerancia', function (): void {
    $requestId = 'solicitud-ts-vencido';
    $ts = (string) now()->subSeconds(301)->getTimestampMs();

    $this->postJson(route('webhooks.mercado-pago'), ['type' => 'payment', 'data' => ['id' => '55']], [
        'x-signature' => firmaWebhookRegresion('55', $requestId, $ts),
        'x-request-id' => $requestId,
    ])->assertUnauthorized();

    $this->assertDatabaseCount('webhooks_mercado_pago', 0);
});

it('firma con el data.id de la query en minúsculas aunque el cuerpo traiga otro valor', function (): void {
    $requestId = 'solicitud-query';

    $this->postJson(route('webhooks.mercado-pago', ['data.id' => 'ABC123', 'type' => 'merchant_order']), [
        'type' => 'merchant_order',
        'data' => ['id' => 'otro-valor'],
    ], [
        'x-signature' => firmaWebhookRegresion('abc123', $requestId, (string) now()->timestamp),
        'x-request-id' => $requestId,
    ])->assertOk();

    $this->assertDatabaseHas('webhooks_mercado_pago', ['request_id' => $requestId, 'data_id' => 'abc123']);
});

it('rechaza la firma calculada con el data.id alfanumérico en mayúsculas', function (): void {
    $requestId = 'solicitud-mayusculas';

    $this->postJson(route('webhooks.mercado-pago', ['data.id' => 'ABC123']), ['type' => 'merchant_order'], [
        'x-signature' => firmaWebhookRegresion('ABC123', $requestId, (string) now()->timestamp),
        'x-request-id' => $requestId,
    ])->assertUnauthorized();
});

it('no libera un anticipo aplicado o retenido cuando Mercado Pago notifica un reembolso', function (string $estado): void {
    ['anticipo' => $anticipo, 'pago' => $pago] = anticipoPagadoRegresion(['estado' => $estado]);

    expect(notificarAnticipoRegresion($pago, 'refunded'))->toBe('procesado')
        ->and($anticipo->fresh()->estado)->toBe($estado)
        ->and($pago->fresh()->estado_mp)->toBe('refunded');

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'anticipo_reembolso_por_conciliar',
        'entidad' => 'anticipo_cita',
        'entidad_id' => $anticipo->id,
    ]);
})->with(['aplicado', 'retenido']);

it('marca como reembolsado un anticipo pagado que aún no se aplicó', function (): void {
    ['anticipo' => $anticipo, 'pago' => $pago] = anticipoPagadoRegresion();

    expect(notificarAnticipoRegresion($pago, 'refunded'))->toBe('procesado')
        ->and($anticipo->fresh()->estado)->toBe('reembolsado');

    $this->assertDatabaseHas('auditoria', ['accion' => 'anticipo_reembolsado', 'entidad_id' => $anticipo->id]);
});

it('procesa el contracargo de un anticipo sin error y lo audita', function (): void {
    ['anticipo' => $anticipo, 'pago' => $pago] = anticipoPagadoRegresion();

    expect(notificarAnticipoRegresion($pago, 'charged_back'))->toBe('procesado')
        ->and($anticipo->fresh()->estado)->toBe('pagado')
        ->and($pago->fresh()->estado_mp)->toBe('charged_back')
        ->and($pago->fresh()->dominio_procesado_at)->not->toBeNull();

    $this->assertDatabaseHas('auditoria', [
        'accion' => 'anticipo_contracargo',
        'entidad' => 'anticipo_cita',
        'entidad_id' => $anticipo->id,
    ]);
});

it('declara el tipo pagable del anticipo con su clase morfológica', function (): void {
    expect(app(AnticipoCitaPagoProcessor::class)->tipoPagable())->toBe((new AnticipoCita)->getMorphClass());
});

it('audita un cobro duplicado aprobado sobre un anticipo ya pagado sin modificarlo', function (): void {
    ['anticipo' => $anticipo, 'pago' => $pago] = anticipoPagadoRegresion();
    Http::fake([
        'api.mercadopago.com/v1/payments/888' => Http::response([
            'id' => '888',
            'status' => 'approved',
            'currency_id' => 'MXN',
            'transaction_amount' => 100.00,
            'external_reference' => $pago->external_reference,
        ]),
    ]);

    expect(app(PagoEnLineaService::class)->procesarNotificacion('888'))->toBe(PagoEnLineaService::RESULTADO_PAGO_ID_DISTINTO)
        ->and($anticipo->fresh()->estado)->toBe('pagado')
        ->and($pago->fresh()->mp_payment_id)->toBe('777');

    $this->assertDatabaseHas('auditoria', [
        'accion' => PagoEnLineaService::AUDITORIA_PAGO_DUPLICADO,
        'entidad' => 'pago_en_linea',
        'entidad_id' => $pago->id,
        'user_id' => null,
    ]);
});
