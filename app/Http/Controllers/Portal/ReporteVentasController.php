<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Http\Requests\Portal\ReporteVentasRequest;
use App\Services\Dinero;
use App\Services\ReporteVentasService;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reportes de ventas del Administrador: resumen, por día, por método de pago
 * y por empleado, con exportación CSV del detalle por día. Las consultas son
 * de solo lectura y no se auditan.
 */
class ReporteVentasController extends Controller
{
    public function __construct(private ReporteVentasService $reporteService) {}

    public function index(ReporteVentasRequest $request): View
    {
        [$desde, $hasta] = $request->rango();

        return view('portal.ventas.reportes', [
            'reporte' => $this->reporteService->generar($desde, $hasta),
            'desde' => $desde,
            'hasta' => $hasta,
            'maxDias' => ReporteVentasService::MAX_DIAS,
        ]);
    }

    /**
     * CSV (UTF-8 con BOM, para Excel) con una fila por día y la fila de
     * totales. Solo contiene fechas, conteos e importes: ningún texto libre
     * que pudiera interpretarse como fórmula.
     */
    public function exportar(ReporteVentasRequest $request): StreamedResponse
    {
        [$desde, $hasta] = $request->rango();
        $reporte = $this->reporteService->generar($desde, $hasta);
        $importe = fn (int $centavos): string => Dinero::deCentavos($centavos);
        $nombre = 'ventas_'.$desde->toDateString().'_'.$hasta->toDateString().'.csv';

        return response()->streamDownload(function () use ($reporte, $importe): void {
            $salida = fopen('php://output', 'wb');
            fwrite($salida, "\xEF\xBB\xBF");
            fputcsv($salida, ['Fecha', 'Ventas', 'Vendido', 'Efectivo', 'Tarjeta', 'Transferencia', 'Anticipo', 'Mercado Pago', 'Reembolsado', 'Neto'], escape: '');

            foreach ($reporte['dias'] as $dia) {
                fputcsv($salida, [
                    $dia['fecha']->toDateString(),
                    $dia['ventas'],
                    $importe($dia['vendido']),
                    $importe($dia['efectivo']),
                    $importe($dia['tarjeta']),
                    $importe($dia['transferencia']),
                    $importe($dia['anticipo']),
                    $importe($dia['mercado_pago']),
                    $importe($dia['reembolsado']),
                    $importe($dia['neto']),
                ], escape: '');
            }

            fputcsv($salida, [
                'Total',
                $reporte['resumen']['ventas'],
                $importe($reporte['resumen']['vendido']),
                $importe(array_sum(array_column($reporte['dias'], 'efectivo'))),
                $importe(array_sum(array_column($reporte['dias'], 'tarjeta'))),
                $importe(array_sum(array_column($reporte['dias'], 'transferencia'))),
                $importe(array_sum(array_column($reporte['dias'], 'anticipo'))),
                $importe(array_sum(array_column($reporte['dias'], 'mercado_pago'))),
                $importe($reporte['resumen']['reembolsado']),
                $importe($reporte['resumen']['neto']),
            ], escape: '');

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
