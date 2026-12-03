<?php

/**
 * Reglas de negocio de `CajaService` (Etapa 6, funcionalidad 4: Caja).
 *
 * - Una sola caja abierta por usuario: comprobada en el servicio (también con
 *   instancias obsoletas) y garantizada por el índice único de la columna
 *   generada `cajas.abierta_usuario_id`.
 * - Arqueo: fondo + ventas en efectivo + ingresos − retiros; tarjeta y
 *   transferencia solo informativos; las ventas de otra caja no cuentan.
 * - Retiros: solo Administrador y nunca por más del efectivo esperado.
 * - Caja cerrada: no admite movimientos ni un segundo cierre.
 * - Auditoría con importes y tipo, sin conceptos ni observaciones.
 *
 * Como en `tests/Feature/Concurrencia`, el bloqueo real (`lockForUpdate`) no es
 * verificable en SQLite en memoria; se valida la relectura del estado dentro
 * de la transacción con instancias obsoletas.
 */

use App\Models\Auditoria;
use App\Models\Caja;
use App\Models\MovimientoCaja;
use App\Models\Pago;
use App\Models\Venta;
use App\Services\CajaService;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
});

/**
 * Registra una venta pagada en la caja con un pago por cada método indicado.
 *
 * @param  array<string, string>  $pagos  método => monto
 */
function cajaServicioVenta(Caja $caja, array $pagos): Venta
{
    static $consecutivo = 0;
    $consecutivo++;

    $venta = Venta::query()->create([
        'folio' => 'VTA-CAJA-'.$consecutivo,
        'caja_id' => $caja->id,
        'usuario_id' => $caja->usuario_id,
        'fecha' => now(),
        'subtotal' => array_sum(array_map('floatval', $pagos)),
        'total' => array_sum(array_map('floatval', $pagos)),
        'estado' => 'pagada',
    ]);

    foreach ($pagos as $metodo => $monto) {
        Pago::query()->create(['venta_id' => $venta->id, 'metodo' => $metodo, 'monto' => $monto]);
    }

    return $venta;
}

describe('apertura', function (): void {
    it('abre la caja del usuario y audita solo el importe', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();

        $caja = app(CajaService::class)->abrir($recepcionista, '500.50');

        expect($caja->fresh())
            ->usuario_id->toBe($recepcionista->id)
            ->estado->toBe('abierta')
            ->monto_inicial->toBe('500.50')
            ->and(app(CajaService::class)->cajaAbiertaDe($recepcionista)?->id)->toBe($caja->id);

        $auditoria = Auditoria::query()->where('accion', 'caja_abierta')->sole();
        expect($auditoria->entidad_id)->toBe($caja->id)
            ->and($auditoria->user_id)->toBe($recepcionista->id)
            ->and($auditoria->datos_nuevos)->toBe(['monto_inicial' => '500.50']);
    });

    it('rechaza una segunda apertura aunque la caja abierta se haya creado por otra vía', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        DB::table('cajas')->insert([
            'usuario_id' => $recepcionista->id,
            'abierta_at' => now(),
            'monto_inicial' => 100,
            'estado' => 'abierta',
        ]);

        expect(fn () => app(CajaService::class)->abrir($recepcionista, '200'))
            ->toThrow(ValidationException::class, CajaService::MENSAJE_CAJA_YA_ABIERTA);
        expect(Caja::query()->count())->toBe(1)
            ->and(Auditoria::query()->where('accion', 'caja_abierta')->count())->toBe(0);
    });

    it('traduce el choque con el índice único en un error de validación', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        Caja::creating(function (Caja $caja): void {
            DB::table('cajas')->insert([
                'usuario_id' => $caja->usuario_id,
                'abierta_at' => now(),
                'monto_inicial' => 1,
                'estado' => 'abierta',
            ]);
        });

        try {
            expect(fn () => app(CajaService::class)->abrir($recepcionista, '200'))
                ->toThrow(ValidationException::class, CajaService::MENSAJE_CAJA_YA_ABIERTA);
        } finally {
            Caja::flushEventListeners();
        }

        expect(Caja::query()->count())->toBe(0);
    });

    it('permite volver a abrir después de cerrar', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $servicio = app(CajaService::class);
        $servicio->cerrar($servicio->abrir($recepcionista, '100'), '100', null, $recepcionista);

        $nueva = $servicio->abrir($recepcionista, '50');

        expect(Caja::query()->where('usuario_id', $recepcionista->id)->count())->toBe(2)
            ->and($servicio->cajaAbiertaDe($recepcionista)?->id)->toBe($nueva->id);
    });

    it('impide al Veterinario abrir caja', function (): void {
        expect(fn () => app(CajaService::class)->abrir(UserFactory::new()->veterinario()->create(), '100'))
            ->toThrow(AuthorizationException::class);
        expect(Caja::query()->count())->toBe(0);
    });

    it('rechaza importes manipulados', function (string $monto): void {
        expect(fn () => app(CajaService::class)->abrir(UserFactory::new()->recepcionista()->create(), $monto))
            ->toThrow(ValidationException::class);
        expect(Caja::query()->count())->toBe(0);
    })->with(['negativo' => '-1', 'tres decimales' => '1.005', 'texto' => 'cien', 'excesivo' => '1000000']);
});

describe('índice único de caja abierta', function (): void {
    it('impide dos cajas abiertas del mismo usuario y admite varias cerradas', function (): void {
        $usuario = UserFactory::new()->recepcionista()->create();
        $fila = fn (string $estado): array => [
            'usuario_id' => $usuario->id,
            'abierta_at' => now(),
            'monto_inicial' => 0,
            'estado' => $estado,
        ];

        DB::table('cajas')->insert([$fila('cerrada'), $fila('cerrada'), $fila('abierta')]);

        expect(fn () => DB::table('cajas')->insert($fila('abierta')))
            ->toThrow(UniqueConstraintViolationException::class);
        expect(DB::table('cajas')->count())->toBe(3);
    });
});

describe('arqueo y cierre', function (): void {
    it('calcula el efectivo esperado y la diferencia con ventas, ingresos y retiros', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $servicio = app(CajaService::class);
        $caja = $servicio->abrir($recepcionista, '500.00');
        cajaServicioVenta($caja, ['efectivo' => '150.25', 'tarjeta' => '300.00']);
        cajaServicioVenta($caja, ['efectivo' => '0.10', 'transferencia' => '80.40']);
        cajaServicioVenta($servicio->abrir($administrador, '0'), ['efectivo' => '999.00']);
        $servicio->registrarMovimiento($caja, 'ingreso', '20.20', 'Cambio adicional', $recepcionista);
        $servicio->registrarMovimiento($caja, 'retiro', '100.00', 'Depósito bancario', $administrador);

        expect($servicio->calcularArqueo($caja))->toBe([
            'monto_inicial' => 50000,
            'ventas_efectivo' => 15035,
            'ingresos' => 2020,
            'retiros' => 10000,
            'reembolsos_efectivo' => 0,
            'esperado_efectivo' => 57055,
            'ventas_tarjeta' => 30000,
            'ventas_transferencia' => 8040,
            'ventas_otros' => 0,
        ]);

        $cerrada = $servicio->cerrar($caja, '565.50', 'Faltan monedas', $recepcionista);

        expect($cerrada->fresh())
            ->estado->toBe('cerrada')
            ->monto_esperado->toBe('570.55')
            ->monto_contado->toBe('565.50')
            ->diferencia->toBe('-5.05')
            ->observaciones_cierre->toBe('Faltan monedas')
            ->cerrada_at->toEqual(now());
    });

    it('rechaza un retiro mayor al efectivo esperado y admite uno igual', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $servicio = app(CajaService::class);
        $caja = $servicio->abrir($administrador, '100.00');
        cajaServicioVenta($caja, ['efectivo' => '50.00', 'tarjeta' => '500.00']);

        expect(fn () => $servicio->registrarMovimiento($caja, 'retiro', '150.01', 'Retiro', $administrador))
            ->toThrow(ValidationException::class, CajaService::MENSAJE_RETIRO_EXCEDE);

        $servicio->registrarMovimiento($caja, 'retiro', '150.00', 'Retiro total', $administrador);

        expect(MovimientoCaja::query()->count())->toBe(1)
            ->and($servicio->calcularArqueo($caja)['esperado_efectivo'])->toBe(0);
    });

    it('solo el Administrador registra retiros y la Recepcionista solo opera su caja', function (): void {
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $otra = UserFactory::new()->recepcionista()->create();
        $servicio = app(CajaService::class);
        $caja = $servicio->abrir($recepcionista, '100');

        expect(fn () => $servicio->registrarMovimiento($caja, 'retiro', '10', 'Retiro', $recepcionista))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $servicio->registrarMovimiento($caja, 'ingreso', '10', 'Ingreso', $otra))
            ->toThrow(AuthorizationException::class);
        expect(fn () => $servicio->cerrar($caja, '100', null, $otra))
            ->toThrow(AuthorizationException::class);

        expect(MovimientoCaja::query()->count())->toBe(0)
            ->and($caja->fresh()->estado)->toBe('abierta');
    });

    it('permite al Administrador operar y cerrar la caja de una Recepcionista', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $recepcionista = UserFactory::new()->recepcionista()->create();
        $servicio = app(CajaService::class);
        $caja = $servicio->abrir($recepcionista, '100');

        $retiro = $servicio->registrarMovimiento($caja, 'retiro', '40', 'Retiro parcial', $administrador);
        $servicio->cerrar($caja, '60', null, $administrador);

        expect($retiro->autorizado_por)->toBe($administrador->id)
            ->and($retiro->usuario_id)->toBe($administrador->id)
            ->and($caja->fresh()->estado)->toBe('cerrada')
            ->and($caja->fresh()->diferencia)->toBe('0.00');
    });

    it('rechaza movimientos y un segundo cierre con una instancia obsoleta de caja cerrada', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $servicio = app(CajaService::class);
        $cajaObsoleta = $servicio->abrir($administrador, '100');
        Caja::query()->whereKey($cajaObsoleta->id)->update(['estado' => 'cerrada', 'cerrada_at' => now()]);

        expect(fn () => $servicio->registrarMovimiento($cajaObsoleta, 'ingreso', '10', 'Ingreso', $administrador))
            ->toThrow(ValidationException::class, CajaService::MENSAJE_CAJA_CERRADA);
        expect(fn () => $servicio->cerrar($cajaObsoleta, '100', null, $administrador))
            ->toThrow(ValidationException::class, CajaService::MENSAJE_CAJA_CERRADA);

        expect(MovimientoCaja::query()->count())->toBe(0)
            ->and(Auditoria::query()->whereIn('accion', ['caja_movimiento', 'caja_cerrada'])->count())->toBe(0)
            ->and($cajaObsoleta->fresh()->monto_contado)->toBeNull();
    });

    it('audita movimientos y cierre con importes y sin conceptos ni observaciones', function (): void {
        $administrador = UserFactory::new()->administrador()->create();
        $servicio = app(CajaService::class);
        $caja = $servicio->abrir($administrador, '100');

        $movimiento = $servicio->registrarMovimiento($caja, 'ingreso', '25.50', 'Concepto confidencial', $administrador);
        $servicio->cerrar($caja, '120', 'Observación confidencial', $administrador);

        $registros = Auditoria::query()->where('entidad', 'caja')->orderBy('id')->get();

        expect($registros->pluck('accion')->all())->toBe(['caja_abierta', 'caja_movimiento', 'caja_cerrada'])
            ->and($registros[1]->datos_nuevos)->toBe(['movimiento_id' => $movimiento->id, 'tipo' => 'ingreso', 'monto' => '25.50'])
            ->and($registros[2]->datos_nuevos)->toBe([
                'estado' => 'cerrada',
                'monto_esperado' => '125.50',
                'monto_contado' => '120.00',
                'diferencia' => '-5.50',
            ])
            ->and($registros->toJson())->not->toContain('confidencial');
    });
});

it('lista en el historial solo las cajas propias para la Recepcionista y todas para el Administrador', function (): void {
    $servicio = app(CajaService::class);
    $administrador = UserFactory::new()->administrador()->create();
    $recepcionista = UserFactory::new()->recepcionista()->create();
    $servicio->abrir($administrador, '0');
    $propia = $servicio->abrir($recepcionista, '0');

    expect($servicio->historial($recepcionista, ['usuario_id' => $administrador->id])->pluck('id')->all())->toBe([$propia->id])
        ->and($servicio->historial($administrador, [])->total())->toBe(2)
        ->and($servicio->historial($administrador, ['usuario_id' => $recepcionista->id])->pluck('id')->all())->toBe([$propia->id]);
});

it('no permite cerrar una caja ni alterar su arqueo por asignación masiva', function (): void {
    $caja = app(CajaService::class)->abrir(UserFactory::new()->recepcionista()->create(), '100');

    $caja->update([
        'estado' => 'cerrada',
        'monto_esperado' => '1.00',
        'monto_contado' => '1.00',
        'diferencia' => '0.00',
    ]);

    expect($caja->fresh())
        ->estado->toBe('abierta')
        ->monto_esperado->toBeNull()
        ->monto_contado->toBeNull()
        ->diferencia->toBeNull();
});
