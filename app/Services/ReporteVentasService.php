<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reportes de ventas (Etapa 6, funcionalidad 7; solo Administrador).
 *
 * - Rango de fechas semiabierto `[desde 00:00, hasta + 1 día 00:00)`, de
 *   como máximo `MAX_DIAS` días.
 * - Las ventas se cuentan por `ventas.fecha` y los reembolsos por
 *   `devoluciones.fecha`: una devolución resta el día en que se entregó el
 *   dinero, no el día de la venta original.
 * - Neto = cobrado − reembolsado. Los importes se suman en centavos
 *   enteros (`round(x * 100)`), igual que el arqueo de caja.
 * - Por empleado: ventas que registró y reembolsos que entregó.
 */
class ReporteVentasService
{
    public const MAX_DIAS = 92;

    /**
     * Genera el reporte del rango indicado.
     *
     * @return array{resumen: array{ventas: int, vendido: int, devoluciones: int, reembolsado: int, neto: int}, dias: list<array{fecha: CarbonImmutable, ventas: int, vendido: int, efectivo: int, tarjeta: int, transferencia: int, anticipo: int, mercado_pago: int, reembolsado: int, neto: int}>, metodos: list<array{metodo: string, cobrado: int, reembolsado: int, neto: int}>, usuarios: list<array{nombre: string, ventas: int, vendido: int, reembolsado: int, neto: int}>}
     */
    public function generar(CarbonImmutable $desde, CarbonImmutable $hasta): array
    {
        $inicio = $desde->startOfDay();
        $fin = $hasta->startOfDay()->addDay();

        $ventasPorDia = $this->ventas($inicio, $fin)
            ->selectRaw('DATE(ventas.fecha) as dia, count(*) as ventas, sum(round(ventas.total * 100)) as centavos')
            ->groupByRaw('DATE(ventas.fecha)')
            ->get()
            ->keyBy('dia');

        $pagosPorDia = DB::table('pagos')
            ->join('ventas', 'ventas.id', '=', 'pagos.venta_id')
            ->where('ventas.fecha', '>=', $inicio)
            ->where('ventas.fecha', '<', $fin)
            ->selectRaw('DATE(ventas.fecha) as dia, pagos.metodo as metodo, sum(round(pagos.monto * 100)) as centavos')
            ->groupByRaw('DATE(ventas.fecha), pagos.metodo')
            ->get();

        $reembolsos = $this->reembolsos($inicio, $fin)
            ->selectRaw('DATE(devoluciones.fecha) as dia, reembolsos.metodo as metodo, sum(round(reembolsos.monto * 100)) as centavos')
            ->groupByRaw('DATE(devoluciones.fecha), reembolsos.metodo')
            ->get();

        $dias = [];

        foreach (CarbonPeriodImmutable::create($inicio, $fin->subDay()) as $fecha) {
            $clave = $fecha->toDateString();
            $pagos = $pagosPorDia->where('dia', $clave);
            $vendido = $this->entero($ventasPorDia->get($clave)?->centavos);
            $reembolsado = $this->sumar($reembolsos->where('dia', $clave));

            $dias[] = [
                'fecha' => $fecha,
                'ventas' => (int) ($ventasPorDia->get($clave)?->ventas ?? 0),
                'vendido' => $vendido,
                'efectivo' => $this->sumar($pagos->where('metodo', CajaService::METODO_EFECTIVO)),
                'tarjeta' => $this->sumar($pagos->where('metodo', CajaService::METODO_TARJETA)),
                'transferencia' => $this->sumar($pagos->where('metodo', CajaService::METODO_TRANSFERENCIA)),
                'anticipo' => $this->sumar($pagos->where('metodo', VentaService::METODO_ANTICIPO)),
                'mercado_pago' => $this->sumar($pagos->where('metodo', 'mercado_pago')),
                'reembolsado' => $reembolsado,
                'neto' => $vendido - $reembolsado,
            ];
        }

        $metodos = collect(VentaService::METODOS_PAGO)
            ->merge($pagosPorDia->pluck('metodo'))
            ->merge($reembolsos->pluck('metodo'))
            ->unique()
            ->map(function (string $metodo) use ($pagosPorDia, $reembolsos): array {
                $cobrado = $this->sumar($pagosPorDia->where('metodo', $metodo));
                $reembolsado = $this->sumar($reembolsos->where('metodo', $metodo));

                return ['metodo' => $metodo, 'cobrado' => $cobrado, 'reembolsado' => $reembolsado, 'neto' => $cobrado - $reembolsado];
            })
            ->values()
            ->all();

        $vendido = array_sum(array_column($dias, 'vendido'));
        $reembolsado = array_sum(array_column($dias, 'reembolsado'));

        return [
            'resumen' => [
                'ventas' => array_sum(array_column($dias, 'ventas')),
                'vendido' => $vendido,
                'devoluciones' => DB::table('devoluciones')->where('fecha', '>=', $inicio)->where('fecha', '<', $fin)->count(),
                'reembolsado' => $reembolsado,
                'neto' => $vendido - $reembolsado,
            ],
            'dias' => $dias,
            'metodos' => $metodos,
            'usuarios' => $this->porUsuario($inicio, $fin),
        ];
    }

    /**
     * Ventas registradas y reembolsos entregados por cada empleado, de mayor
     * a menor importe neto.
     *
     * @return list<array{nombre: string, ventas: int, vendido: int, reembolsado: int, neto: int}>
     */
    private function porUsuario(CarbonImmutable $inicio, CarbonImmutable $fin): array
    {
        $ventas = $this->ventas($inicio, $fin)
            ->selectRaw('ventas.usuario_id as usuario_id, count(*) as ventas, sum(round(ventas.total * 100)) as centavos')
            ->groupBy('ventas.usuario_id')
            ->get()
            ->keyBy('usuario_id');

        $reembolsos = $this->reembolsos($inicio, $fin)
            ->selectRaw('devoluciones.usuario_id as usuario_id, sum(round(reembolsos.monto * 100)) as centavos')
            ->groupBy('devoluciones.usuario_id')
            ->get()
            ->keyBy('usuario_id');

        $ids = $ventas->keys()->merge($reembolsos->keys())->filter()->unique();
        $nombres = User::query()->whereKey($ids->all())->pluck('name', 'id');

        return $ventas->keys()->merge($reembolsos->keys())->unique()
            ->map(function (mixed $usuarioId) use ($ventas, $reembolsos, $nombres): array {
                $vendido = $this->entero($ventas->get($usuarioId)?->centavos);
                $reembolsado = $this->entero($reembolsos->get($usuarioId)?->centavos);

                return [
                    'nombre' => $usuarioId === null || $usuarioId === ''
                        ? 'Tienda en línea'
                        : (string) ($nombres->get((int) $usuarioId) ?? 'Usuario eliminado'),
                    'ventas' => (int) ($ventas->get($usuarioId)?->ventas ?? 0),
                    'vendido' => $vendido,
                    'reembolsado' => $reembolsado,
                    'neto' => $vendido - $reembolsado,
                ];
            })
            ->sortByDesc('neto')
            ->values()
            ->all();
    }

    /**
     * Consulta base de las ventas del rango.
     */
    private function ventas(CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return DB::table('ventas')
            ->where('ventas.fecha', '>=', $inicio)
            ->where('ventas.fecha', '<', $fin);
    }

    /**
     * Consulta base de los reembolsos de las devoluciones del rango.
     */
    private function reembolsos(CarbonImmutable $inicio, CarbonImmutable $fin): Builder
    {
        return DB::table('reembolsos')
            ->join('devoluciones', 'devoluciones.id', '=', 'reembolsos.devolucion_id')
            ->where('devoluciones.fecha', '>=', $inicio)
            ->where('devoluciones.fecha', '<', $fin);
    }

    /**
     * Suma los centavos de un grupo de filas agregadas.
     *
     * @param  Collection<int, object>  $filas
     */
    private function sumar(Collection $filas): int
    {
        return $filas->sum(fn (object $fila): int => $this->entero($fila->centavos));
    }

    /**
     * Normaliza un agregado de centavos (puede llegar como cadena, flotante o null).
     */
    private function entero(mixed $valor): int
    {
        return (int) round((float) ($valor ?? 0));
    }
}
