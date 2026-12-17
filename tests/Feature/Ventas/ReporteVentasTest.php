<?php

/**
 * Reporte de ventas (`ReporteVentasService`, Etapa 6, funcionalidad 7).
 *
 * - Ventas por `ventas.fecha` y reembolsos por `devoluciones.fecha`.
 * - Totales por día, por método y por empleado; neto = cobrado − reembolsado.
 * - Rango de 92 días como máximo; solo el Administrador.
 * - CSV con una fila por día del rango y la fila de totales.
 */

use App\Models\User;
use App\Models\Venta;
use App\Services\CajaService;
use App\Services\DevolucionService;
use App\Services\ReporteVentasService;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Database\Factories\AnticipoCitaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 09:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Registra una venta de un servicio con los pagos indicados.
 *
 * @param  list<array{metodo: string, monto: string}>  $pagos
 */
function reporteVenta(User $usuario, string $precio, array $pagos): Venta
{
    $servicio = ServicioFactory::new()->create(['precio' => $precio]);

    return app(VentaService::class)->registrar([
        'servicios' => [['servicio_id' => $servicio->id, 'cantidad' => 1]],
        'pagos' => $pagos,
    ], $usuario);
}

/**
 * Escenario: dos ventas el 3 de diciembre (Ana) y una el 4 (Beto), con la
 * devolución el 4 de la venta en efectivo del día 3.
 *
 * @return array{0: User, 1: User}
 */
function reporteEscenario(): array
{
    $ana = UserFactory::new()->administrador()->create(['name' => 'Ana Admin']);
    $beto = UserFactory::new()->recepcionista()->create(['name' => 'Beto Caja']);
    app(CajaService::class)->abrir($ana, '500.00');
    app(CajaService::class)->abrir($beto, '500.00');

    $efectivo = reporteVenta($ana, '100.00', [['metodo' => 'efectivo', 'monto' => '100.00']]);
    reporteVenta($ana, '250.50', [['metodo' => 'tarjeta', 'monto' => '200.00'], ['metodo' => 'transferencia', 'monto' => '50.50']]);

    test()->travelTo(CarbonImmutable::parse('2026-12-04 10:00:00'));
    reporteVenta($beto, '80.00', [['metodo' => 'efectivo', 'monto' => '80.00']]);
    app(DevolucionService::class)->registrar($efectivo, [
        'motivo' => 'Prueba',
        'lineas' => [['venta_detalle_id' => $efectivo->detalles()->sole()->id, 'cantidad' => '1', 'destino' => null]],
    ], $ana, $ana);

    return [$ana, $beto];
}

it('resume las ventas y los reembolsos por día, método y empleado', function (): void {
    reporteEscenario();

    $reporte = app(ReporteVentasService::class)->generar(CarbonImmutable::parse('2026-12-03'), CarbonImmutable::parse('2026-12-05'));

    expect($reporte['resumen'])->toBe(['ventas' => 3, 'vendido' => 43050, 'devoluciones' => 1, 'reembolsado' => 10000, 'neto' => 33050])
        ->and(count($reporte['dias']))->toBe(3)
        ->and($reporte['dias'][0])->toMatchArray(['ventas' => 2, 'vendido' => 35050, 'efectivo' => 10000, 'tarjeta' => 20000, 'transferencia' => 5050, 'reembolsado' => 0])
        ->and($reporte['dias'][1])->toMatchArray(['ventas' => 1, 'vendido' => 8000, 'efectivo' => 8000, 'reembolsado' => 10000, 'neto' => -2000])
        ->and($reporte['dias'][2])->toMatchArray(['ventas' => 0, 'vendido' => 0, 'neto' => 0])
        ->and(collect($reporte['metodos'])->firstWhere('metodo', 'efectivo'))->toBe(['metodo' => 'efectivo', 'cobrado' => 18000, 'reembolsado' => 10000, 'neto' => 8000])
        ->and($reporte['usuarios'])->toBe([
            ['nombre' => 'Ana Admin', 'ventas' => 2, 'vendido' => 35050, 'reembolsado' => 10000, 'neto' => 25050],
            ['nombre' => 'Beto Caja', 'ventas' => 1, 'vendido' => 8000, 'reembolsado' => 0, 'neto' => 8000],
        ]);
});

it('muestra el reporte al Administrador y lo niega a los demás roles', function (): void {
    [$ana, $beto] = reporteEscenario();

    $this->actingAs($ana)
        ->get(route('portal.ventas.reportes', ['desde' => '2026-12-01', 'hasta' => '2026-12-04']))
        ->assertOk()
        ->assertSee('$430.50')
        ->assertSee('-$100.00')
        ->assertSee('Beto Caja');

    $this->actingAs($beto)->get(route('portal.ventas.reportes'))->assertForbidden();
    $this->actingAs($beto)->get(route('portal.ventas.reportes.exportar'))->assertForbidden();
    $this->actingAs(UserFactory::new()->veterinario()->create())->get(route('portal.ventas.reportes'))->assertForbidden();
});

it('identifica las ventas sin usuario como tienda en línea y desglosa Mercado Pago', function (): void {
    $admin = UserFactory::new()->administrador()->create();
    $cita = CitaFactory::new()->confirmada()->create();
    $anticipo = AnticipoCitaFactory::new()->create([
        'cita_id' => $cita->id,
        'monto' => '100.00',
        'estado' => 'retenido',
    ]);
    app(VentaService::class)->registrarCargoAnticipo($anticipo, 'pago-mercado-pago-456');

    $reporte = app(ReporteVentasService::class)->generar(CarbonImmutable::parse('2026-12-03'), CarbonImmutable::parse('2026-12-03'));

    expect($reporte['usuarios'])->toBe([
        ['nombre' => 'Tienda en línea', 'ventas' => 1, 'vendido' => 10000, 'reembolsado' => 0, 'neto' => 10000],
    ])
        ->and($reporte['dias'][0])->toMatchArray(['anticipo' => 0, 'mercado_pago' => 10000])
        ->and(collect($reporte['metodos'])->firstWhere('metodo', 'mercado_pago'))
        ->toBe(['metodo' => 'mercado_pago', 'cobrado' => 10000, 'reembolsado' => 0, 'neto' => 10000]);

    $this->actingAs($admin)
        ->get(route('portal.ventas.reportes', ['desde' => '2026-12-03', 'hasta' => '2026-12-03']))
        ->assertOk()
        ->assertSee('Tienda en línea')
        ->assertSee('Mercado Pago');
});

it('valida el rango de fechas', function (array $filtros, string $campo): void {
    $admin = UserFactory::new()->administrador()->create();

    $this->actingAs($admin)
        ->get(route('portal.ventas.reportes', $filtros))
        ->assertSessionHasErrors($campo);
})->with([
    'más de 92 días' => [['desde' => '2026-01-01', 'hasta' => '2026-12-01'], 'hasta'],
    'final anterior' => [['desde' => '2026-12-03', 'hasta' => '2026-12-01'], 'hasta'],
    'inicio futuro sin final' => [['desde' => '2026-12-20'], 'hasta'],
    'formato inválido' => [['desde' => '03/12/2026'], 'desde'],
]);

it('exporta el CSV con una fila por día y los totales', function (): void {
    [$ana] = reporteEscenario();

    $respuesta = $this->actingAs($ana)
        ->get(route('portal.ventas.reportes.exportar', ['desde' => '2026-12-03', 'hasta' => '2026-12-04']))
        ->assertOk()
        ->assertHeader('content-type', 'text/csv; charset=UTF-8')
        ->assertDownload('ventas_2026-12-03_2026-12-04.csv');

    $lineas = preg_split('/\R/', trim(substr($respuesta->streamedContent(), 3)));

    expect($lineas)->toBe([
        'Fecha,Ventas,Vendido,Efectivo,Tarjeta,Transferencia,Anticipo,"Mercado Pago",Reembolsado,Neto',
        '2026-12-03,2,350.50,100.00,200.00,50.50,0.00,0.00,0.00,350.50',
        '2026-12-04,1,80.00,80.00,0.00,0.00,0.00,0.00,100.00,-20.00',
        'Total,3,430.50,180.00,200.00,50.50,0.00,0.00,100.00,330.50',
    ]);
});
