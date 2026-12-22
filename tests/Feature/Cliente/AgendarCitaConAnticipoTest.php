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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('el formulario agenda sin anticipo ni aviso de pagos y el detalle no ofrece pagar', function (): void {
    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);
    $escenario = citaOnlineEscenario();

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.create', [
            'mascota_id' => $escenario['mascotas'][0]->id,
            'profesional_id' => $escenario['profesional']->id,
            'servicios' => [$escenario['servicio']->id],
            'fecha' => '2026-12-07',
        ]))
        ->assertOk()
        ->assertSee($escenario['servicio']->nombre)
        ->assertSee('Agendar cita')
        ->assertDontSee('Continuar al pago')
        ->assertDontSee('Pagos en línea no disponibles')
        ->assertDontSee('anticipo');

    $cita = citaOnlineAgendar($escenario);

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.show', $cita))
        ->assertOk()
        ->assertDontSee('Anticipo')
        ->assertDontSee('Pagar anticipo')
        ->assertSee('Cancelar cita');

    expect(Route::has('cliente.citas.pago'))->toBeFalse();
});

it('agenda la cita como pendiente sin anticipo ni pago, aunque Mercado Pago no esté configurado', function (): void {
    config([
        'mercadopago.access_token' => null,
        'mercadopago.webhook_secret' => null,
    ]);
    $escenario = citaOnlineEscenario();
    Http::preventStrayRequests();

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario))
        ->assertRedirect(route('cliente.citas.show', Cita::query()->sole()->id))
        ->assertSessionHas('success');

    $cita = Cita::query()->sole();

    expect($cita->estado)->toBe('pendiente')
        ->and($cita->retenida_hasta)->toBeNull()
        ->and($cita->inicio->toDateTimeString())->toBe('2026-12-07 10:00:00');

    $this->assertDatabaseCount('anticipo_citas', 0);
    $this->assertDatabaseCount('pagos_en_linea', 0);
    $this->assertDatabaseHas('auditoria', ['accion' => 'cita_agendada_en_linea', 'entidad_id' => $cita->id]);
    Http::assertNothingSent();
});

it('permite agendar otra cita para otra mascota sin esperar un pago', function (): void {
    $escenario = citaOnlineEscenario(cantidadMascotas: 2);

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario))
        ->assertSessionHasNoErrors();

    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario, mascotaIndice: 1, inicio: '2026-12-07T11:00'))
        ->assertSessionHasNoErrors();

    expect(Cita::query()->pluck('estado')->all())->toBe(['pendiente', 'pendiente']);
});

it('limita las citas futuras abiertas del cliente según la configuración', function (): void {
    config(['clinica.citas_en_linea.maximo_abiertas' => 2]);
    $escenario = citaOnlineEscenario();
    $primera = citaOnlineAgendar($escenario, CarbonImmutable::parse('2026-12-07 10:00:00'));
    citaOnlineAgendar($escenario, CarbonImmutable::parse('2026-12-07 11:00:00'))->update(['estado' => 'confirmada']);
    $tercera = citaOnlineDatos($escenario, inicio: '2026-12-07T12:00');

    $this->actingAs($escenario['cuenta'])
        ->get(route('cliente.citas.create'))
        ->assertSee('Ya tienes 2 citas próximas');

    $this->post(route('cliente.citas.store'), $tercera)
        ->assertSessionHasErrors(['cita' => 'Ya tienes 2 citas próximas, el máximo para agendar en línea. Cancela una o espera a que pase; si necesitas otra, comunícate con la clínica.']);
    $this->assertDatabaseCount('citas', 2);

    // Las canceladas ya no cuentan.
    $primera->update(['estado' => 'cancelada']);
    $this->post(route('cliente.citas.store'), $tercera)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('citas', 3);
});

it('el límite no cuenta las citas pasadas ni las de otros clientes, y no aplica al personal', function (): void {
    config(['clinica.citas_en_linea.maximo_abiertas' => 1]);
    $escenario = citaOnlineEscenario();
    $otro = citaOnlineEscenario();
    citaOnlineAgendar($otro);
    citaOnlineAgendar($escenario);

    app(CitaService::class)->schedule(
        $escenario['mascotas'][0],
        $escenario['propietario'],
        $escenario['profesional'],
        Servicio::query()->whereKey($escenario['servicio']->id)->get(),
        CarbonImmutable::parse('2026-12-07 11:00:00'),
        false,
        null,
        UserFactory::new()->recepcionista()->create()->id,
    );
    expect(Cita::query()->where('propietario_id', $escenario['propietario']->id)->count())->toBe(2);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 11:45:00'));
    $this->actingAs($escenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($escenario, inicio: '2026-12-08T10:00'))
        ->assertSessionHasNoErrors();
});

it('permite que solo uno de dos clientes conserve el mismo horario', function (): void {
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $segundoEscenario['profesional'] = $primerEscenario['profesional'];
    $segundoEscenario['servicio'] = $primerEscenario['servicio'];

    $this->actingAs($primerEscenario['cuenta'])
        ->post(route('cliente.citas.store'), citaOnlineDatos($primerEscenario))
        ->assertSessionHasNoErrors();

    $this->actingAs($segundoEscenario['cuenta'])
        ->from(route('cliente.citas.create'))
        ->post(route('cliente.citas.store'), citaOnlineDatos($segundoEscenario))
        ->assertSessionHasErrors('inicio');

    $this->assertDatabaseCount('citas', 1);
    $this->assertDatabaseCount('anticipo_citas', 0);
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

it('libera una retención vencida registrada antes y vuelve a ofrecer el horario', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineConAnticipoPrevio($escenario);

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
    $vencida = citaOnlineConAnticipoPrevio($primerEscenario);

    $this->travelTo(CarbonImmutable::parse('2026-12-07 07:31:00'));

    $nueva = citaOnlineAgendar($segundoEscenario);

    expect($nueva->estado)->toBe('pendiente')
        ->and($vencida->fresh()->estado)->toBe('expirada')
        ->and($vencida->fresh()->retenida_hasta)->toBeNull();
});

it('difiere la liberación de retenciones hasta el commit de la transacción externa', function (): void {
    $primerEscenario = citaOnlineEscenario();
    $segundoEscenario = citaOnlineEscenario();
    $vencida = citaOnlineConAnticipoPrevio($primerEscenario);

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
    $cita = citaOnlineConAnticipoPrevio($escenario);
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
    $citaExpirada = citaOnlineConAnticipoPrevio($primerEscenario);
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
        ->and($citaNueva->fresh()->estado)->toBe('pendiente')
        ->and($pago->fresh()->estado_mp)->toBe('refunded');
});

it('reembolsa el anticipo si la cancelación ocurre con 24 horas de anticipación', function (): void {
    citaOnlineHabilitarPagos();
    $escenario = citaOnlineEscenario();
    $cita = citaOnlineConAnticipoPrevio($escenario, CarbonImmutable::parse('2026-12-08 10:00:00'));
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
    $cita = citaOnlineConAnticipoPrevio($escenario);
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
    $cita = citaOnlineConAnticipoPrevio($escenario);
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
    $cita = citaOnlineConAnticipoPrevio($escenario);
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
    return app(AnticipoCitaService::class)->agendar(
        $escenario['cuenta'],
        $escenario['mascotas'][0]->id,
        $escenario['profesional']->id,
        [$escenario['servicio']->id],
        $inicio ?? CarbonImmutable::parse('2026-12-07 10:00:00'),
    );
}

/**
 * Reproduce una cita agendada con el flujo anterior (retención de 30 minutos
 * y anticipo de 150 pesos pendiente de pago) para probar los datos ya
 * registrados: aviso de pago, reembolsos, retención e inasistencia.
 *
 * @param  array{
 *     cuenta: User,
 *     propietario: Propietario,
 *     mascotas: list<Mascota>,
 *     profesional: Profesional,
 *     servicio: Servicio
 * }  $escenario
 */
function citaOnlineConAnticipoPrevio(array $escenario, ?CarbonImmutable $inicio = null): Cita
{
    citaOnlineHabilitarPagos();

    return DB::transaction(function () use ($escenario, $inicio): Cita {
        $cita = app(CitaService::class)->schedule(
            $escenario['mascotas'][0],
            $escenario['propietario'],
            $escenario['profesional'],
            Servicio::query()->whereKey($escenario['servicio']->id)->get(),
            $inicio ?? CarbonImmutable::parse('2026-12-07 10:00:00'),
            false,
            null,
            (int) $escenario['cuenta']->getKey(),
            null,
            'pendiente_pago',
            CarbonImmutable::now()->addMinutes(30),
        );
        $anticipo = AnticipoCita::query()->create([
            'cita_id' => $cita->id,
            'monto' => '150.00',
            'estado' => 'pendiente',
        ]);
        app(PagoEnLineaService::class)->registrarPago($anticipo, 15000);

        return $cita;
    });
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
