<?php

use App\Models\AnticipoCita;
use App\Models\Cita;
use App\Models\Mascota;
use App\Models\PagoEnLinea;
use App\Models\Profesional;
use App\Models\Propietario;
use App\Models\Servicio;
use App\Models\User;
use App\Services\AnticipoCitaService;
use App\Services\CitaService;
use App\Services\Pagos\PagoEnLineaService;
use Carbon\CarbonImmutable;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('muestra la disponibilidad de pago y los controles de la cita en el portal', function (): void {
    $escenario = citaOnlineEscenario();

    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.create'))
        ->assertOk()
        ->assertSee('Pagos en línea no disponibles');

    citaOnlineHabilitarPagos();

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.create', [
            'mascota_id' => $escenario['mascotas'][0]->id,
            'profesional_id' => $escenario['profesional']->id,
            'servicios' => [$escenario['servicio']->id],
            'fecha' => '2026-12-07',
        ]))
        ->assertOk()
        ->assertSee($escenario['servicio']->nombre)
        ->assertSee('Continuar al pago');

    $cita = citaOnlineAgendar($escenario);

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.show', $cita))
        ->assertOk()
        ->assertSee('Anticipo de la cita')
        ->assertSee('Pagar anticipo')
        ->assertSee('Cancelar cita');
});

it('retiene el horario y cobra el anticipo antes de redirigir a Checkout Pro', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();

    Http::preventStrayRequests();
    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01CITA123',
            'status' => 'created',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01CITA123',
        ], 201),
    ]);

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario))
        ->assertRedirect('https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01CITA123');

    $cita = Cita::query()->sole();
    $anticipo = AnticipoCita::query()->sole();
    $pago = PagoEnLinea::query()->sole();

    expect($cita->estado)->toBe('pendiente_pago')
        ->and($cita->retenida_hasta->toDateTimeString())->toBe('2026-12-07 07:30:00')
        ->and($anticipo->monto)->toBe('150.00')
        ->and($anticipo->estado)->toBe('pendiente')
        ->and($pago->monto)->toBe(15000)
        ->and($pago->mp_order_id)->toBe('ORD01CITA123')
        ->and($pago->preference_id)->toBeNull();

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/orders'
        && $request->hasHeader('X-Idempotency-Key', $pago->idempotency_key)
        && $request->data()['type'] === 'online'
        && $request->data()['processing_mode'] === 'manual'
        && $request->data()['total_amount'] === '150.00'
        && $request->data()['external_reference'] === $pago->external_reference
        && $request->data()['payer'] === ['email' => $escenario['cuenta']->email]
        && $request->data()['items'][0]['unit_price'] === '150.00'
        && $request->data()['items'][0]['quantity'] === 1
        && $request->data()['expiration_time'] === PagoEnLineaService::vigenciaHasta($cita->retenida_hasta, $pago->created_at)
        && $request->data()['config']['online']['success_url'] === route('cliente.pagos.retorno', ['external_reference' => $pago->external_reference])
        && $request->data()['config']['online']['auto_return'] === 'approved'
        && $request->data()['config']['payment_method']['not_allowed_types'] === ['ticket', 'atm']
        && ! array_key_exists('notification_url', $request->data()));
});

it('no registra citas si los pagos en línea están deshabilitados', function (): void {
    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);
    $escenario = citaOnlineEscenario();
    Http::preventStrayRequests();

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario))
        ->assertServiceUnavailable();

    $this->assertDatabaseCount('citas', 0);
    $this->assertDatabaseCount('anticipo_citas', 0);
    $this->assertDatabaseCount('pagos_en_linea', 0);
    Http::assertNothingSent();
});

it('calcula el 30 por ciento con mínimo de 100 pesos sin superar el precio total', function (string $precio, string $anticipoEsperado): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $escenario['servicio']->update(['precio' => $precio]);

    $cita = citaOnlineAgendar($escenario);

    expect($cita->anticipo()->firstOrFail()->monto)->toBe($anticipoEsperado);
})->with([
    'aplica el mínimo' => ['200.00', '100.00'],
    'no supera el precio' => ['50.00', '50.00'],
    'calcula el porcentaje' => ['500.00', '150.00'],
]);

it('limita a una retención activa por cuenta aunque se elija otra mascota y horario', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario(cantidadMascotas: 2);

    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01CITA456',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01CITA456',
        ], 201),
    ]);

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario))
        ->assertRedirect();

    $this->actingAs($escenario['cuenta'])
        ->from(route('cliente.citas.create'))
        ->post(route('cliente.citas.store'), citaOnlineDatos(
            $escenario,
            mascotaIndice: 1,
            inicio: '2026-12-07T11:00',
        ))
        ->assertSessionHasErrors('cita');

    $this->assertDatabaseCount('citas', 1);
    $this->assertDatabaseCount('anticipo_citas', 1);
    Http::assertSentCount(1);
});

it('permite que solo uno de dos clientes conserve el mismo horario', function (): void {
    citaOnlineHabilitarPagos();
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $segundoEscenario['profesional'] = $primerEscenario['profesional'];
    $segundoEscenario['servicio'] = $primerEscenario['servicio'];

    Http::fake([
        'api.mercadopago.com/v1/orders' => Http::response([
            'id' => 'ORD01CITA789',
            'checkout_url' => 'https://www.mercadopago.com.mx/checkout/v1/redirect?order_id=ORD01CITA789',
        ], 201),
    ]);

    $this->actingAs($primerEscenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($primerEscenario))
        ->assertRedirect();

    $this->actingAs($segundoEscenario['cuenta'])
        ->from(route('cliente.citas.create'))
        ->post(route('cliente.citas.store'), citaOnlineDatos($segundoEscenario))
        ->assertSessionHasErrors('inicio');

    $this->assertDatabaseCount('citas', 1);
    $this->assertDatabaseCount('anticipo_citas', 1);
    Http::assertSentCount(1);
});

it('impide consultar horarios de mascotas vinculadas a otra cuenta', function (): void {
    $escenario = citaOnlineEscenario();
    $otraCuenta = UserFactory::new()->propietario()->create();

    $this->actingAs($otraCuenta)
        ->getJson(route('cliente.citas.horarios', [
            'mascota_id' => $escenario['mascotas'][0]->id,
            'profesional_id' => $escenario['profesional']->id,
            'servicios' => [$escenario['servicio']->id],
            'fecha' => '2026-12-07',
        ]))
        ->assertNotFound();

    $this->assertDatabaseCount('citas', 0);
});

it('libera una retención vencida y vuelve a ofrecer el horario', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:31:00'));

    $respuesta = $this->actingAs($escenario['cuenta'])
        ->getJson(route('cliente.citas.horarios', [
            'mascota_id' => $escenario['mascotas'][0]->id,
            'profesional_id' => $escenario['profesional']->id,
            'servicios' => [$escenario['servicio']->id],
            'fecha' => '2026-12-07',
        ]))
        ->assertOk();

    expect($respuesta->json('horarios'))->toContain('10:00')
        ->and($cita->fresh()->estado)->toBe('expirada')
        ->and($cita->fresh()->retenida_hasta)->toBeNull();
});

it('agenda sobre un horario con retención vencida y libera esa retención', function (): void {
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $segundoEscenario['profesional'] = $primerEscenario['profesional'];
    $segundoEscenario['servicio'] = $primerEscenario['servicio'];
    $vencida = citaOnlineAgendar($primerEscenario);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:31:00'));

    $nueva = citaOnlineAgendar($segundoEscenario);

    expect($nueva->estado)->toBe('pendiente_pago')
        ->and($vencida->fresh()->estado)->toBe('expirada')
        ->and($vencida->fresh()->retenida_hasta)->toBeNull();
});

it('difiere la liberación de retenciones hasta el commit de la transacción externa', function (): void {
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $vencida = citaOnlineAgendar($primerEscenario);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:31:00'));

    DB::transaction(function () use ($segundoEscenario, $vencida): void {
        citaOnlineAgendar($segundoEscenario);

        expect($vencida->fresh()->estado)->toBe('pendiente_pago');
    });

    expect($vencida->fresh()->estado)->toBe('expirada');
});

it('confirma la cita al validar el pago aprobado en el webhook', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario);
    $anticipo = $cita->anticipo()->firstOrFail();
    $pago = $anticipo->pagoEnLinea()->firstOrFail();
    $paymentId = '123456789';
    // Pago heredado de Preferences: el único que recibe avisos `payment`.
    $pago->forceFill(['preference_id' => 'preferencia-heredada-'.$pago->id])->save();

    Http::fake([
        "api.mercadopago.com/v1/payments/{$paymentId}" => Http::response([
            'id' => (int) $paymentId,
            'status' => 'approved',
            'currency_id' => 'MXN',
            'transaction_amount' => 150,
            'external_reference' => $pago->external_reference,
            'date_approved' => now()->toIso8601String(),
        ]),
    ]);

    $requestId = 'cita-pago-aprobado';
    $this->postJson(route('webhooks.mercado-pago'), [
        'type' => 'payment',
        'data' => ['id' => $paymentId],
    ], [
        'x-signature' => citaOnlineFirma($paymentId, $requestId),
        'x-request-id' => $requestId,
    ])->assertOk();

    expect($cita->fresh()->estado)->toBe('confirmada')
        ->and($anticipo->fresh()->estado)->toBe('pagado')
        ->and($pago->fresh()->estado_mp)->toBe('approved')
        ->and($pago->fresh()->dominio_procesado_at)->not->toBeNull();
});

it('reembolsa un pago aprobado tarde cuando otro cliente ya ocupa el horario', function (): void {
    citaOnlineHabilitarPagos();
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $segundoEscenario['profesional'] = $primerEscenario['profesional'];
    $segundoEscenario['servicio'] = $primerEscenario['servicio'];
    $citaExpirada = citaOnlineAgendar($primerEscenario);
    $pago = $citaExpirada->anticipo()->firstOrFail()->pagoEnLinea()->firstOrFail();
    // Pago heredado de Preferences: el único que recibe avisos `payment`.
    $pago->forceFill(['preference_id' => 'preferencia-heredada-'.$pago->id])->save();

    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:31:00'));
    app(CitaService::class)->liberarRetencionesVencidas();
    $citaNueva = citaOnlineAgendar($segundoEscenario);
    $paymentId = '123456789';

    Http::fake([
        "api.mercadopago.com/v1/payments/{$paymentId}" => Http::response([
            'id' => (int) $paymentId,
            'status' => 'approved',
            'currency_id' => 'MXN',
            'transaction_amount' => 150,
            'external_reference' => $pago->external_reference,
        ]),
        "api.mercadopago.com/v1/payments/{$paymentId}/refunds" => Http::response([
            'id' => 987654321,
            'status' => 'approved',
        ], 201),
    ]);

    $requestId = 'cita-pago-tardio';
    $this->postJson(route('webhooks.mercado-pago'), [
        'type' => 'payment',
        'data' => ['id' => $paymentId],
    ], [
        'x-signature' => citaOnlineFirma($paymentId, $requestId),
        'x-request-id' => $requestId,
    ])->assertOk();

    expect($citaExpirada->fresh()->estado)->toBe('expirada')
        ->and($citaExpirada->anticipo()->firstOrFail()->estado)->toBe('reembolsado')
        ->and($citaNueva->fresh()->estado)->toBe('pendiente_pago')
        ->and($pago->fresh()->estado_mp)->toBe('refunded');
});

it('reembolsa el anticipo si la cancelación ocurre con 24 horas de anticipación', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario, CarbonImmutable::parse('2026-12-08 10:00:00'));
    $pago = citaOnlineMarcarPagado($cita);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:00:00'));

    Http::fake([
        'api.mercadopago.com/v1/payments/123456789/refunds' => Http::response([
            'id' => 987654321,
            'status' => 'approved',
        ], 201),
    ]);

    $this->actingAs($escenario['cuenta'])
        ->patch(route('cliente.citas.cancelar', $cita))
        ->assertRedirect(route('cliente.citas.show', $cita));

    expect($cita->fresh()->estado)->toBe('cancelada')
        ->and($cita->anticipo()->firstOrFail()->estado)->toBe('reembolsado')
        ->and($pago->fresh()->estado_mp)->toBe('refunded');

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.mercadopago.com/v1/payments/123456789/refunds'
        && $request->hasHeader('X-Idempotency-Key'));
});

it('reembolsa el anticipo cuando la clínica cancela la cita', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario);
    citaOnlineMarcarPagado($cita);

    Http::fake([
        'api.mercadopago.com/v1/payments/123456789/refunds' => Http::response([
            'id' => 987654321,
            'status' => 'approved',
        ], 201),
    ]);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->patch(route('portal.citas.cancelar', $cita))
        ->assertRedirect(route('portal.citas.index'));

    expect($cita->fresh()->estado)->toBe('cancelada')
        ->and($cita->anticipo()->firstOrFail()->estado)->toBe('reembolsado');
});

it('retiene el anticipo y registra un cargo si la cancelación ocurre con menos de 24 horas', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario);
    citaOnlineMarcarPagado($cita);
    $cita->update(['estado' => 'confirmada', 'retenida_hasta' => null]);
    Http::preventStrayRequests();

    $this->actingAs($escenario['cuenta'])
        ->patch(route('cliente.citas.cancelar', $cita))
        ->assertRedirect(route('cliente.citas.show', $cita));

    $this->assertDatabaseHas('anticipo_citas', [
        'cita_id' => $cita->id,
        'estado' => 'retenido',
    ]);
    $this->assertDatabaseHas('ventas', [
        'cita_id' => $cita->id,
        'canal' => 'en_linea',
        'estado' => 'pagada',
        'total' => '150.00',
    ]);
    $this->assertDatabaseHas('venta_detalles', [
        'descripcion' => 'Anticipo no reembolsable',
        'total' => '150.00',
    ]);
    Http::assertNothingSent();
});

it('retiene el anticipo y registra el cargo cuando la cita queda como inasistencia', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineAgendar($escenario);
    citaOnlineMarcarPagado($cita);
    $cita->update(['estado' => 'confirmada', 'retenida_hasta' => null]);
    $this->travelTo(CarbonImmutable::parse('2026-12-07 10:30:00'));
    Http::preventStrayRequests();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->patch(route('portal.citas.no-asistio', $cita))
        ->assertRedirect();

    expect($cita->fresh()->estado)->toBe('no_asistio')
        ->and($cita->anticipo()->firstOrFail()->estado)->toBe('retenido');

    $this->assertDatabaseHas('ventas', [
        'cita_id' => $cita->id,
        'canal' => 'en_linea',
        'estado' => 'pagada',
        'total' => '150.00',
    ]);
    Http::assertNothingSent();
});

/**
 * @return array{
 *     cuenta: User,
 *     propietario: Propietario,
 *     mascotas: list<Mascota>,
 *     profesional: Profesional,
 *     servicio: Servicio
 * }
 */
function citaOnlineEscenario(int $cantidadMascotas = 1): array
{
    $cuenta = UserFactory::new()->propietario()->create();
    $propietario = PropietarioFactory::new()->create();
    $propietario->forceFill(['user_id' => $cuenta->id])->save();

    VinculacionPropietarioFactory::new()->activa()->create([
        'propietario_id' => $propietario->id,
        'user_id' => $cuenta->id,
        'solicitada_por' => $cuenta->id,
        'verificada_por' => $cuenta->id,
    ]);

    $mascotas = collect(range(1, $cantidadMascotas))
        ->map(fn (int $indice) => MascotaFactory::new()
            ->conPropietario($propietario)
            ->create(['nombre' => 'Mascota '.$indice]))
        ->all();

    return [
        'cuenta' => $cuenta,
        'propietario' => $propietario,
        'mascotas' => $mascotas,
        'profesional' => ProfesionalFactory::new()
            ->conHorario([1, 2, 3, 4, 5, 6, 7], '09:00', '13:00')
            ->create(),
        'servicio' => ServicioFactory::new()
            ->duracion(30)
            ->create(['precio' => '500.00']),
    ];
}

/**
 * @param  array{
 *     cuenta: User,
 *     propietario: Propietario,
 *     mascotas: list<Mascota>,
 *     profesional: Profesional,
 *     servicio: Servicio
 * }  $escenario
 * @return array{mascota_id: int, profesional_id: int, servicios: list<int>, inicio: string}
 */
function citaOnlineDatos(array $escenario, int $mascotaIndice = 0, string $inicio = '2026-12-07T10:00'): array
{
    return [
        'mascota_id' => $escenario['mascotas'][$mascotaIndice]->id,
        'profesional_id' => $escenario['profesional']->id,
        'servicios' => [$escenario['servicio']->id],
        'inicio' => $inicio,
    ];
}

/**
 * @param  array{
 *     cuenta: User,
 *     propietario: Propietario,
 *     mascotas: list<Mascota>,
 *     profesional: Profesional,
 *     servicio: Servicio
 * }  $escenario
 */
function citaOnlineAgendar(array $escenario, ?CarbonImmutable $inicio = null): Cita
{
    citaOnlineHabilitarPagos();

    return app(AnticipoCitaService::class)->agendar(
        $escenario['cuenta'],
        $escenario['mascotas'][0]->id,
        $escenario['profesional']->id,
        [$escenario['servicio']->id],
        $inicio ?? CarbonImmutable::parse('2026-12-07 10:00:00'),
    );
}

function citaOnlineMarcarPagado(Cita $cita): PagoEnLinea
{
    $anticipo = $cita->anticipo()->firstOrFail();
    $anticipo->update(['estado' => 'pagado']);

    $pago = $anticipo->pagoEnLinea()->firstOrFail();
    $pago->forceFill([
        'mp_payment_id' => '123456789',
        'estado_mp' => 'approved',
        'aprobado_at' => now(),
    ])->save();

    return $pago;
}

function citaOnlineHabilitarPagos(): void
{
    config([
        'mercadopago.access_token' => 'test-access-token',
        'mercadopago.webhook_secret' => 'test-webhook-secret',
    ]);
}

function citaOnlineFirma(string $dataId, string $requestId): string
{
    $timestamp = now()->timestamp;
    $manifiesto = "id:{$dataId};request-id:{$requestId};ts:{$timestamp};";
    $firma = hash_hmac('sha256', $manifiesto, 'test-webhook-secret');

    return "ts={$timestamp},v1={$firma}";
}
