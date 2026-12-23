<?php

namespace App\Services;

use App\Models\Caja;
use App\Models\Devolucion;
use App\Models\DevolucionDetalle;
use App\Models\Pago;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaDetalleLote;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Devoluciones de ventas y sus reembolsos (Etapa 6, funcionalidad 6).
 *
 * Reglas de negocio aprobadas:
 *
 * - La registra quien opera una caja abierta: el Administrador directamente;
 *   la Recepcionista, solo sobre sus ventas y con la autorización de un
 *   Administrador (`AutorizacionAdministradorService`).
 * - Plazo máximo configurable (`clinica.devoluciones.plazo_dias`, 30 días
 *   naturales por defecto) contado desde la fecha de la venta.
 * - El reembolso se paga con el mismo método del pago original. Si la venta
 *   se pagó con varios métodos, el reembolso se asigna a los pagos en orden
 *   de registro, sin superar lo que queda por reembolsar de cada uno.
 * - El pago con método `anticipo` (anticipo de cita pagado en línea) no se
 *   reembolsa desde mostrador: solo se reembolsa lo cobrado con métodos de
 *   mostrador (efectivo, tarjeta y transferencia) y la devolución no
 *   modifica `anticipo_citas`. Si lo solicitado excede lo reembolsable en
 *   mostrador, la devolución se rechaza.
 * - Cada línea de producto se reingresa al inventario (a los mismos lotes
 *   que consumió la venta, del último al primero) o se registra como merma
 *   (no vuelve a las existencias). Los servicios solo reembolsan dinero.
 * - Devoluciones parciales: el importe se prorratea en centavos sobre el
 *   acumulado de la línea, de modo que devolver todo en varias veces suma
 *   exactamente el total de la línea.
 * - Las ventas de la tienda en línea no se devuelven aquí: su reembolso sale de
 *   Mercado Pago (`DevolucionPedidoService`), con las mismas reglas de plazo,
 *   cantidades e importes.
 * - Estado de la venta: `devuelta_parcial` o `devuelta` (esta última libera
 *   la cita o la atención para cobrarlas de nuevo).
 */
class DevolucionService
{
    public const ESTADO_PROCESADA = 'procesada';

    public const DESTINO_REINGRESO = 'reingreso';

    public const DESTINO_MERMA = 'merma';

    /**
     * @var list<string>
     */
    public const DESTINOS = [self::DESTINO_REINGRESO, self::DESTINO_MERMA];

    public const ACCION_AUTORIZADA = 'devolucion_venta';

    public const MENSAJE_SIN_CAJA = 'Abre tu caja antes de registrar una devolución.';

    public function __construct(
        private InventarioService $inventarioService = new InventarioService,
        private CajaService $cajaService = new CajaService,
        private AuditoriaService $auditoriaService = new AuditoriaService,
    ) {}

    /**
     * Días naturales del plazo de devolución.
     */
    public function plazoDias(): int
    {
        return max(1, (int) config('clinica.devoluciones.plazo_dias', 30));
    }

    /**
     * Último instante en que se admite devolver la venta: el final del día
     * que resulta de sumar el plazo a la fecha de la venta.
     */
    public function fechaLimite(Venta $venta): CarbonImmutable
    {
        return CarbonImmutable::parse($venta->fecha)->addDays($this->plazoDias())->endOfDay();
    }

    /**
     * Indica si la venta todavía admite una devolución (no está devuelta del
     * todo y sigue en plazo).
     */
    public function admiteDevolucion(Venta $venta): bool
    {
        return $venta->canal !== 'en_linea'
            && $venta->estado !== VentaService::ESTADO_DEVUELTA
            && CarbonImmutable::now()->lessThanOrEqualTo($this->fechaLimite($venta));
    }

    /**
     * Líneas de la venta con lo vendido, lo devuelto y lo que aún se puede
     * devolver (cantidades en milésimas e importes en centavos).
     *
     * @return Collection<int, array{detalle: VentaDetalle, vendida: int, devuelta: int, disponible: int, importe_devuelto: int, importe_disponible: int}>
     */
    public function lineas(Venta $venta): Collection
    {
        $detalles = VentaDetalle::query()
            ->where('venta_id', $venta->id)
            ->with([
                'producto' => fn ($query) => $query->withTrashed()->select(['id', 'codigo', 'nombre', 'unidad_base']),
                'servicio' => fn ($query) => $query->withTrashed()->select(['id', 'codigo', 'nombre']),
            ])
            ->withSum('devoluciones as cantidad_devuelta', 'cantidad')
            ->withSum('devoluciones as monto_devuelto', 'monto')
            ->orderBy('id')
            ->get();

        return $detalles->map(fn (VentaDetalle $detalle): array => $this->resumenLinea($detalle))->toBase();
    }

    /**
     * Registra la devolución dentro de una transacción (`attempts: 3`).
     *
     * Orden de bloqueo: caja abierta de quien registra → venta → productos
     * (id ascendente) → lotes.
     * El bloqueo de la venta serializa dos devoluciones simultáneas de la
     * misma venta, de modo que nunca se devuelve más de lo vendido.
     *
     * @param  array{motivo: string, lineas: list<array{venta_detalle_id: int, cantidad: string, destino?: ?string}>}  $datos
     *
     * @throws ValidationException
     */
    public function registrar(
        Venta $venta,
        array $datos,
        User $user,
        User $autorizador,
        ?string $ip = null,
        ?string $userAgent = null,
    ): Devolucion {
        $solicitadas = collect($datos['lineas'])
            ->filter(fn (array $linea): bool => trim((string) ($linea['cantidad'] ?? '')) !== '' && (float) $linea['cantidad'] > 0)
            ->values();

        if ($solicitadas->isEmpty()) {
            throw ValidationException::withMessages(['lineas' => 'Indica la cantidad a devolver de al menos una línea.']);
        }

        return DB::transaction(function () use ($venta, $datos, $solicitadas, $user, $autorizador, $ip, $userAgent): Devolucion {
            $caja = $this->bloquearCajaAbiertaDe($user);
            $bloqueada = Venta::query()->whereKey($venta->getKey())->lockForUpdate()->firstOrFail();

            if ($bloqueada->canal === 'en_linea') {
                throw ValidationException::withMessages([
                    'lineas' => 'Esta venta es de la tienda en línea. Registra la devolución desde su pedido.',
                ]);
            }

            if ($bloqueada->estado === VentaService::ESTADO_DEVUELTA) {
                throw ValidationException::withMessages(['lineas' => 'Esta venta ya se devolvió por completo.']);
            }

            if (CarbonImmutable::now()->greaterThan($this->fechaLimite($bloqueada))) {
                throw ValidationException::withMessages([
                    'lineas' => 'El plazo de '.$this->plazoDias().' días para devolver esta venta venció el '.$this->fechaLimite($bloqueada)->format('d/m/Y').'.',
                ]);
            }

            $aDevolver = $this->calcularLineas($bloqueada, $solicitadas);
            $total = array_sum(array_column($aDevolver, 'monto'));

            if ($total <= 0) {
                throw ValidationException::withMessages(['lineas' => 'El importe a reembolsar debe ser mayor que cero.']);
            }

            $asignaciones = $this->asignarReembolso($bloqueada, $total);
            $efectivo = collect($asignaciones)->where('metodo', CajaService::METODO_EFECTIVO)->sum('monto');

            if ($efectivo > $this->cajaService->calcularArqueo($caja)['esperado_efectivo']) {
                throw ValidationException::withMessages([
                    'lineas' => 'Tu caja no tiene efectivo suficiente para reembolsar '.Dinero::formatear($efectivo).'.',
                ]);
            }

            $devolucion = Devolucion::query()->create([
                'folio' => 'DEV-'.Str::upper((string) Str::ulid()),
                'venta_id' => $bloqueada->id,
                'usuario_id' => $user->id,
                'autorizado_por' => $autorizador->id,
                'fecha' => now(),
                'motivo' => trim($datos['motivo']),
                'total' => Dinero::deCentavos($total),
                'estado' => self::ESTADO_PROCESADA,
            ]);

            $this->registrarLineas($devolucion, $aDevolver, $user);

            foreach ($asignaciones as $asignacion) {
                Reembolso::query()->create([
                    'devolucion_id' => $devolucion->id,
                    'pago_id' => $asignacion['pago_id'],
                    'caja_id' => $caja->id,
                    'metodo' => $asignacion['metodo'],
                    'monto' => Dinero::deCentavos($asignacion['monto']),
                ]);
            }

            $this->actualizarEstadoVenta($bloqueada);

            $this->auditoriaService->registrar(
                'venta_devuelta',
                'venta',
                $bloqueada->id,
                null,
                [
                    'folio' => $devolucion->folio,
                    'venta' => $bloqueada->folio,
                    'caja_id' => $caja->id,
                    'total' => Dinero::deCentavos($total),
                    'lineas' => count($aDevolver),
                    'mermas' => count(array_filter($aDevolver, fn (array $linea): bool => $linea['destino'] === self::DESTINO_MERMA)),
                    'metodos' => array_values(array_unique(array_column($asignaciones, 'metodo'))),
                    'autorizado_por' => $autorizador->id,
                    'estado_venta' => $bloqueada->estado,
                ],
                $user->id,
                $ip,
                $userAgent,
            );

            return $devolucion;
        }, attempts: 3);
    }

    /**
     * Valida las líneas solicitadas contra lo que queda por devolver y calcula
     * el importe de cada una. La venta debe estar bloqueada.
     *
     * @param  Collection<int, array{venta_detalle_id: int, cantidad: string, destino?: ?string}>  $solicitadas
     * @return list<array{detalle: VentaDetalle, milesimas: int, destino: ?string, monto: int}>
     *
     * @throws ValidationException
     */
    public function calcularLineas(Venta $venta, Collection $solicitadas): array
    {
        $lineas = $this->lineas($venta)->keyBy(fn (array $linea): int => $linea['detalle']->id);
        $aDevolver = [];

        foreach ($solicitadas as $linea) {
            $detalleId = (int) $linea['venta_detalle_id'];
            $resumen = $lineas->get($detalleId);
            $campo = "lineas.{$detalleId}.cantidad";

            if ($resumen === null) {
                throw ValidationException::withMessages(['lineas' => 'Una de las líneas no pertenece a esta venta.']);
            }

            $detalle = $resumen['detalle'];
            $esProducto = $detalle->tipo === VentaService::TIPO_PRODUCTO;
            $milesimas = $this->milesimas((string) $linea['cantidad'], $esProducto, $campo);

            if ($milesimas > $resumen['disponible']) {
                throw ValidationException::withMessages([
                    $campo => 'De «'.$detalle->descripcion.'» solo quedan '.$this->formatearCantidad($resumen['disponible'], $esProducto).' por devolver.',
                ]);
            }

            $destino = $esProducto ? ($linea['destino'] ?? null) : null;

            if ($esProducto && ! in_array($destino, self::DESTINOS, true)) {
                throw ValidationException::withMessages([
                    "lineas.{$detalleId}.destino" => 'Indica si «'.$detalle->descripcion.'» vuelve al inventario o es merma.',
                ]);
            }

            $aDevolver[] = [
                'detalle' => $detalle,
                'milesimas' => $milesimas,
                'destino' => $destino,
                'monto' => $this->importeProrrateado($resumen, $milesimas),
            ];
        }

        return $aDevolver;
    }

    /**
     * Guarda las líneas de la devolución y aplica su destino en el inventario.
     * Debe llamarse dentro de una transacción con la venta bloqueada.
     *
     * @param  list<array{detalle: VentaDetalle, milesimas: int, destino: ?string, monto: int}>  $lineas
     */
    public function registrarLineas(Devolucion $devolucion, array $lineas, ?User $user): void
    {
        $this->inventarioService->bloquearProductos(array_map(
            fn (array $linea): ?int => $linea['destino'] === self::DESTINO_REINGRESO ? $linea['detalle']->producto_id : null,
            $lineas,
        ));

        foreach ($lineas as $linea) {
            $this->devolverLinea($devolucion, $linea, $user);
        }
    }

    /**
     * Marca la venta como `devuelta` o `devuelta_parcial` según lo pendiente.
     */
    public function actualizarEstadoVenta(Venta $venta): void
    {
        $completa = $this->lineas($venta)->every(fn (array $linea): bool => $linea['disponible'] === 0);
        $venta->update(['estado' => $completa ? VentaService::ESTADO_DEVUELTA : VentaService::ESTADO_DEVUELTA_PARCIAL]);
    }

    /**
     * Resumen de una línea con las sumas de sus devoluciones ya cargadas.
     *
     * @return array{detalle: VentaDetalle, vendida: int, devuelta: int, disponible: int, importe_devuelto: int, importe_disponible: int}
     */
    private function resumenLinea(VentaDetalle $detalle): array
    {
        $vendida = (int) round((float) $detalle->getRawOriginal('cantidad') * 1000);
        $devuelta = (int) round((float) ($detalle->getAttribute('cantidad_devuelta') ?? 0) * 1000);
        $total = Dinero::aCentavos((string) $detalle->getRawOriginal('total'));
        $importeDevuelto = (int) round((float) ($detalle->getAttribute('monto_devuelto') ?? 0) * 100);

        return [
            'detalle' => $detalle,
            'vendida' => $vendida,
            'devuelta' => $devuelta,
            'disponible' => max(0, $vendida - $devuelta),
            'importe_devuelto' => $importeDevuelto,
            'importe_disponible' => max(0, $total - $importeDevuelto),
        ];
    }

    /**
     * Importe (centavos) de devolver `$milesimas` de la línea: la parte
     * proporcional del acumulado devuelto menos lo ya reembolsado. Al
     * devolver el resto de la línea se reembolsa exactamente lo pendiente.
     *
     * @param  array{detalle: VentaDetalle, vendida: int, devuelta: int, disponible: int, importe_devuelto: int, importe_disponible: int}  $resumen
     */
    private function importeProrrateado(array $resumen, int $milesimas): int
    {
        if ($milesimas === $resumen['disponible']) {
            return $resumen['importe_disponible'];
        }

        $total = $resumen['importe_devuelto'] + $resumen['importe_disponible'];
        $acumulado = intdiv($total * ($resumen['devuelta'] + $milesimas) + intdiv($resumen['vendida'], 2), $resumen['vendida']);

        return max(0, min($resumen['importe_disponible'], $acumulado - $resumen['importe_devuelto']));
    }

    /**
     * Reparte el reembolso entre los pagos de mostrador de la venta, en orden
     * de registro, sin superar lo pendiente de reembolsar de cada pago.
     *
     * El pago con método `anticipo` se excluye: el anticipo se pagó en línea
     * y no se reembolsa desde la caja.
     *
     * @return list<array{pago_id: int, metodo: string, monto: int}>
     *
     * @throws ValidationException Si lo pendiente de los pagos de mostrador no cubre el reembolso.
     */
    private function asignarReembolso(Venta $venta, int $total): array
    {
        $pagos = Pago::query()->where('venta_id', $venta->id)->orderBy('id')->get(['id', 'metodo', 'monto']);
        $pagoAnticipo = $pagos->firstWhere('metodo', VentaService::METODO_ANTICIPO);
        $pagosMostrador = $pagos->where('metodo', '!=', VentaService::METODO_ANTICIPO)->values();
        $reembolsado = Reembolso::query()
            ->whereIn('pago_id', $pagosMostrador->modelKeys())
            ->get(['pago_id', 'monto'])
            ->groupBy('pago_id')
            ->map(fn (Collection $reembolsos): int => $reembolsos->sum(fn (Reembolso $reembolso): int => Dinero::aCentavos((string) $reembolso->getRawOriginal('monto'))));

        $disponibles = $pagosMostrador->mapWithKeys(fn (Pago $pago): array => [
            $pago->id => max(0, Dinero::aCentavos((string) $pago->getRawOriginal('monto')) - (int) $reembolsado->get($pago->id, 0)),
        ]);
        $reembolsable = (int) $disponibles->sum();

        if ($total > $reembolsable) {
            if ($pagoAnticipo !== null) {
                throw ValidationException::withMessages([
                    'lineas' => 'Esta venta se pagó en parte con el anticipo de la cita ('
                        .Dinero::formatear(Dinero::aCentavos((string) $pagoAnticipo->getRawOriginal('monto')))
                        .'), que no se reembolsa en mostrador. Solo puedes reembolsar hasta '
                        .Dinero::formatear($reembolsable).' y la devolución solicitada es de '
                        .Dinero::formatear($total).'.',
                ]);
            }

            throw ValidationException::withMessages(['lineas' => 'Los pagos de la venta no cubren el reembolso solicitado.']);
        }

        $pendiente = $total;
        $asignaciones = [];

        foreach ($pagosMostrador as $pago) {
            if ($pendiente === 0) {
                break;
            }

            $monto = min((int) $disponibles->get($pago->id), $pendiente);

            if ($monto > 0) {
                $asignaciones[] = ['pago_id' => $pago->id, 'metodo' => $pago->metodo, 'monto' => $monto];
                $pendiente -= $monto;
            }
        }

        return $asignaciones;
    }

    /**
     * Crea la línea de la devolución y, si es un producto, descuenta la
     * cantidad de los lotes consumidos (del último al primero) y la reingresa
     * al inventario o la deja como merma.
     *
     * @param  array{detalle: VentaDetalle, milesimas: int, destino: ?string, monto: int}  $linea
     */
    private function devolverLinea(Devolucion $devolucion, array $linea, ?User $user): void
    {
        $detalle = $linea['detalle'];
        $reingresa = $linea['destino'] === self::DESTINO_REINGRESO;

        DevolucionDetalle::query()->create([
            'devolucion_id' => $devolucion->id,
            'venta_detalle_id' => $detalle->id,
            'cantidad' => number_format($linea['milesimas'] / 1000, 3, '.', ''),
            'monto' => Dinero::deCentavos($linea['monto']),
            'condicion_producto' => $linea['destino'],
            'reingresa_inventario' => $reingresa,
        ]);

        if ($detalle->tipo !== VentaService::TIPO_PRODUCTO) {
            return;
        }

        $pendiente = $linea['milesimas'];
        $consumos = VentaDetalleLote::query()
            ->where('venta_detalle_id', $detalle->id)
            ->with('lote')
            ->orderByDesc('id')
            ->lockForUpdate()
            ->get();

        foreach ($consumos as $consumo) {
            if ($pendiente === 0) {
                break;
            }

            $libre = (int) round((float) $consumo->getRawOriginal('cantidad') * 1000)
                - (int) round((float) $consumo->getRawOriginal('cantidad_devuelta') * 1000);
            $tomada = min($libre, $pendiente);

            if ($tomada <= 0) {
                continue;
            }

            $consumo->update([
                'cantidad_devuelta' => ((int) round((float) $consumo->getRawOriginal('cantidad_devuelta') * 1000) + $tomada) / 1000,
            ]);
            $pendiente -= $tomada;

            if ($reingresa && $consumo->lote !== null) {
                $this->inventarioService->reingresarALote(
                    $consumo->lote,
                    $tomada,
                    $user,
                    'Devolución '.$devolucion->folio,
                    Devolucion::class,
                    $devolucion->id,
                );
            }
        }
    }

    /**
     * Bloquea la caja abierta de quien registra la devolución.
     *
     * @throws ValidationException
     */
    private function bloquearCajaAbiertaDe(User $user): Caja
    {
        $caja = Caja::query()
            ->where('usuario_id', $user->id)
            ->where('estado', CajaService::ESTADO_ABIERTA)
            ->lockForUpdate()
            ->first();

        if ($caja === null) {
            throw ValidationException::withMessages(['caja' => self::MENSAJE_SIN_CAJA]);
        }

        return $caja;
    }

    /**
     * Convierte la cantidad a milésimas: hasta tres decimales en productos y
     * enteros en servicios.
     *
     * @throws ValidationException
     */
    private function milesimas(string $cantidad, bool $esProducto, string $campo): int
    {
        $patron = $esProducto ? '/^\d{1,4}(?:\.\d{1,3})?$/' : '/^\d{1,2}$/';

        if (preg_match($patron, trim($cantidad)) !== 1) {
            throw ValidationException::withMessages([
                $campo => $esProducto ? 'La cantidad debe tener como máximo tres decimales.' : 'La cantidad de un servicio debe ser un número entero.',
            ]);
        }

        [$enteros, $decimales] = array_pad(explode('.', trim($cantidad)), 2, '');

        return (int) $enteros * 1000 + (int) str_pad($decimales, 3, '0');
    }

    /**
     * Cantidad legible a partir de milésimas.
     */
    private function formatearCantidad(int $milesimas, bool $esProducto): string
    {
        return $esProducto ? rtrim(rtrim(number_format($milesimas / 1000, 3, '.', ''), '0'), '.') : (string) intdiv($milesimas, 1000);
    }
}
