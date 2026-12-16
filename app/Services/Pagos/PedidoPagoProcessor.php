<?php

namespace App\Services\Pagos;

use App\Models\Devolucion;
use App\Models\DevolucionDetalle;
use App\Models\LoteInventario;
use App\Models\Pago;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use App\Models\Reembolso;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Models\VentaDetalleLote;
use App\Services\AuditoriaService;
use App\Services\DevolucionService;
use App\Services\Dinero;
use App\Services\InventarioService;
use App\Services\VentaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class PedidoPagoProcessor implements ProcesadorPagoEnLinea
{
    /**
     * Método de pago y de reembolso de las ventas en línea.
     */
    public const METODO_MERCADO_PAGO = 'mercado_pago';

    /**
     * Motivos de cancelación que admiten reconfirmar el pedido si después
     * llega un pago aprobado (reserva vencida o reintento tras un rechazo).
     * Cualquier otro motivo provoca el reembolso automático del pago.
     *
     * @var list<string>
     */
    public const MOTIVOS_RECONFIRMABLES = ['expirado', 'pago_rechazado'];

    public function __construct(
        private VentaService $ventaService,
        private MercadoPagoClient $mercadoPago,
        private AuditoriaService $auditoriaService,
        private InventarioService $inventarioService,
    ) {}

    public function tipoPagable(): string
    {
        return (new Pedido)->getMorphClass();
    }

    public function aprobado(PagoEnLinea $pago): void
    {
        $reembolsar = DB::transaction(function () use ($pago): bool {
            $pedido = Pedido::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pedido->venta_id !== null || $pedido->estado === Pedido::ESTADO_REEMBOLSADO) {
                return false;
            }

            if (
                $pedido->estado === Pedido::ESTADO_CANCELADO
                && ! in_array($pedido->cancelado_motivo, self::MOTIVOS_RECONFIRMABLES, true)
            ) {
                return true;
            }

            $detalles = $pedido->detalles()->orderBy('id')->get();
            $lineas = $detalles->map(fn (PedidoDetalle $detalle): array => [
                'producto_id' => (int) $detalle->producto_id,
                'cantidad' => (string) $detalle->getRawOriginal('cantidad'),
                'precio_unitario' => (string) $detalle->getRawOriginal('precio_unitario'),
                'total' => (string) $detalle->getRawOriginal('total'),
            ])->all();

            try {
                $venta = $this->ventaService->registrarEnLinea(
                    $lineas,
                    $pedido->propietario_id === null ? null : (int) $pedido->propietario_id,
                    $pago,
                );
            } catch (ValidationException) {
                $estadoAnterior = $pedido->estado;
                $pedido->update([
                    'estado' => Pedido::ESTADO_CANCELADO,
                    'reservado_hasta' => null,
                    'cancelado_motivo' => 'sin_existencias',
                ]);
                $this->auditoriaService->registrar(
                    'pedido_cancelado_sin_existencias',
                    'pedido',
                    $pedido->id,
                    ['estado' => $estadoAnterior],
                    ['estado' => Pedido::ESTADO_CANCELADO, 'motivo' => 'sin_existencias'],
                    null,
                    null,
                    null,
                );

                return true;
            }

            $estadoAnterior = $pedido->estado;
            $pedido->update([
                'estado' => Pedido::ESTADO_PAGADO,
                'reservado_hasta' => null,
                'venta_id' => $venta->id,
                'cancelado_motivo' => null,
            ]);
            $this->auditoriaService->registrar(
                'pedido_pagado',
                'pedido',
                $pedido->id,
                ['estado' => $estadoAnterior],
                [
                    'estado' => Pedido::ESTADO_PAGADO,
                    'venta_id' => $venta->id,
                    'total' => Dinero::deCentavos($pago->monto),
                ],
                null,
                null,
                null,
            );

            return false;
        }, attempts: 3);

        if ($reembolsar) {
            $this->solicitarReembolsoSinExistencias($pago);
        }
    }

    public function rechazado(PagoEnLinea $pago): void
    {
        DB::transaction(function () use ($pago): void {
            $pedido = Pedido::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pedido->estado !== Pedido::ESTADO_PENDIENTE_PAGO) {
                return;
            }

            $pedido->update([
                'estado' => Pedido::ESTADO_CANCELADO,
                'reservado_hasta' => null,
                'cancelado_motivo' => 'pago_rechazado',
            ]);
            $this->auditoriaService->registrar(
                'pedido_pago_rechazado',
                'pedido',
                $pedido->id,
                ['estado' => Pedido::ESTADO_PENDIENTE_PAGO],
                ['estado' => Pedido::ESTADO_CANCELADO, 'motivo' => 'pago_rechazado'],
                null,
                null,
                null,
            );
        }, attempts: 3);
    }

    public function reembolsado(PagoEnLinea $pago): void
    {
        $this->aplicarReembolso($pago, null, null, null);
    }

    /**
     * Aplica el reembolso solicitado por un Administrador y lo registra en auditoría.
     */
    public function reembolsadoPorAdministrador(
        PagoEnLinea $pago,
        User $actor,
        ?string $ip = null,
        ?string $userAgent = null,
    ): void {
        $this->aplicarReembolso($pago, $actor, $ip, $userAgent);
    }

    /**
     * Registra un contracargo: no revierte la venta ni el inventario, pero
     * deja constancia para conciliación. La entrega queda bloqueada porque
     * el pago local ya no está `approved` (ver `PedidoService::entregar()`).
     */
    public function contracargo(PagoEnLinea $pago): void
    {
        DB::transaction(function () use ($pago): void {
            $pedido = Pedido::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->auditoriaService->registrar(
                'pedido_contracargo',
                'pedido',
                $pedido->id,
                null,
                [
                    'estado' => $pedido->estado,
                    'venta_id' => $pedido->venta_id,
                    'total' => Dinero::deCentavos($pago->monto),
                    'mp_payment_id' => $pago->mp_payment_id,
                ],
                null,
                null,
                null,
            );
        }, attempts: 3);
    }

    /**
     * Aplica un reembolso ya confirmado por Mercado Pago.
     *
     * El pedido se vuelve a bloquear y su estado se revalida aquí, después de
     * la llamada a la API, para cerrar la carrera con la entrega:
     *
     * - `pagado` o `listo_para_recoger`: la mercancía sigue en la clínica y se
     *   reingresa a los mismos lotes que consumió la venta.
     * - `entregado`: la mercancía ya salió; se registra el reembolso sin tocar
     *   el inventario y se deja una auditoría para conciliación.
     *
     * Si existe venta, se registra una devolución completa con su reembolso
     * por `mercado_pago` (sin caja) y la venta queda `devuelta`, de modo que
     * el reporte de ventas resta el ingreso el día del reembolso.
     */
    private function aplicarReembolso(
        PagoEnLinea $pago,
        ?User $actor,
        ?string $ip,
        ?string $userAgent,
    ): void {
        DB::transaction(function () use ($pago, $actor, $ip, $userAgent): void {
            $pedido = Pedido::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($pedido->estado === Pedido::ESTADO_REEMBOLSADO) {
                return;
            }

            $pagoBloqueado = PagoEnLinea::query()
                ->whereKey($pago->getKey())
                ->lockForUpdate()
                ->firstOrFail();
            $pagoBloqueado->forceFill([
                'estado_mp' => 'refunded',
                'reembolsado_at' => $pagoBloqueado->reembolsado_at ?? now(),
            ])->save();

            $estadoAnterior = $pedido->estado;
            $reingresaInventario = in_array(
                $estadoAnterior,
                [Pedido::ESTADO_PAGADO, Pedido::ESTADO_LISTO_PARA_RECOGER],
                true,
            );
            $devolucion = $pedido->venta_id === null
                ? null
                : $this->registrarDevolucion($pedido, $pagoBloqueado, $reingresaInventario, $actor);

            $pedido->update([
                'estado' => Pedido::ESTADO_REEMBOLSADO,
                'reservado_hasta' => null,
            ]);

            if ($estadoAnterior === Pedido::ESTADO_ENTREGADO) {
                $this->auditoriaService->registrar(
                    'pedido_reembolso_entregado_por_conciliar',
                    'pedido',
                    $pedido->id,
                    ['estado' => $estadoAnterior],
                    [
                        'estado' => Pedido::ESTADO_REEMBOLSADO,
                        'total' => Dinero::deCentavos($pagoBloqueado->monto),
                        'mp_payment_id' => $pagoBloqueado->mp_payment_id,
                        'motivo' => 'Se reembolsó un pedido ya entregado; la mercancía no se reingresó al inventario.',
                    ],
                    $actor?->getKey(),
                    $ip,
                    $userAgent,
                );
            }

            $this->auditoriaService->registrar(
                'pedido_reembolsado',
                'pedido',
                $pedido->id,
                ['estado' => $estadoAnterior],
                [
                    'estado' => Pedido::ESTADO_REEMBOLSADO,
                    'total' => Dinero::deCentavos($pagoBloqueado->monto),
                    'devolucion' => $devolucion?->folio,
                    'reingreso_inventario' => $devolucion !== null && $reingresaInventario,
                ],
                $actor?->getKey(),
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    /**
     * Registra la devolución completa de la venta en línea del pedido, su
     * reembolso por Mercado Pago y, si corresponde, el reingreso a los lotes.
     *
     * Debe llamarse dentro de una transacción con el pedido bloqueado.
     */
    private function registrarDevolucion(
        Pedido $pedido,
        PagoEnLinea $pago,
        bool $reingresaInventario,
        ?User $actor,
    ): ?Devolucion {
        $venta = Venta::query()
            ->whereKey($pedido->venta_id)
            ->lockForUpdate()
            ->firstOrFail();

        if ($venta->estado === VentaService::ESTADO_DEVUELTA) {
            return null;
        }

        $detalles = VentaDetalle::query()
            ->where('venta_id', $venta->id)
            ->orderBy('id')
            ->get();
        $productoIds = $detalles
            ->where('tipo', VentaService::TIPO_PRODUCTO)
            ->pluck('producto_id')
            ->filter()
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->sort()
            ->values();

        if ($reingresaInventario) {
            Producto::query()
                ->withTrashed()
                ->whereKey($productoIds->all())
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);
        }

        $devolucion = Devolucion::query()->create([
            'folio' => 'DEV-'.Str::upper((string) Str::ulid()),
            'venta_id' => $venta->id,
            'usuario_id' => $actor?->getKey(),
            'autorizado_por' => $actor?->getKey(),
            'fecha' => now(),
            'motivo' => 'Reembolso en Mercado Pago del pedido '.$pedido->folio.'.',
            'total' => $venta->getRawOriginal('total'),
            'estado' => DevolucionService::ESTADO_PROCESADA,
        ]);

        foreach ($detalles as $detalle) {
            $esProducto = $detalle->tipo === VentaService::TIPO_PRODUCTO;
            $reingresa = $reingresaInventario && $esProducto;

            DevolucionDetalle::query()->create([
                'devolucion_id' => $devolucion->id,
                'venta_detalle_id' => $detalle->id,
                'cantidad' => $detalle->getRawOriginal('cantidad'),
                'monto' => $detalle->getRawOriginal('total'),
                'condicion_producto' => $reingresa ? DevolucionService::DESTINO_REINGRESO : null,
                'reingresa_inventario' => $reingresa,
            ]);

            if (! $esProducto) {
                continue;
            }

            $consumos = VentaDetalleLote::query()
                ->where('venta_detalle_id', $detalle->id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($consumos as $consumo) {
                $libre = (int) round((float) $consumo->getRawOriginal('cantidad') * 1000)
                    - (int) round((float) $consumo->getRawOriginal('cantidad_devuelta') * 1000);

                if ($libre <= 0) {
                    continue;
                }

                $consumo->update(['cantidad_devuelta' => $consumo->getRawOriginal('cantidad')]);

                if ($reingresa) {
                    $this->inventarioService->reingresarALote(
                        LoteInventario::query()->findOrFail($consumo->lote_id),
                        $libre,
                        $actor,
                        'Reembolso del pedido '.$pedido->folio,
                        Pedido::class,
                        (int) $pedido->getKey(),
                    );
                }
            }
        }

        $pagoVenta = Pago::query()
            ->where('venta_id', $venta->id)
            ->where('metodo', self::METODO_MERCADO_PAGO)
            ->orderBy('id')
            ->first();

        Reembolso::query()->create([
            'devolucion_id' => $devolucion->id,
            'pago_id' => $pagoVenta?->id,
            'caja_id' => null,
            'metodo' => self::METODO_MERCADO_PAGO,
            'monto' => $venta->getRawOriginal('total'),
            'referencia' => $pago->mp_payment_id,
        ]);

        $venta->update(['estado' => VentaService::ESTADO_DEVUELTA]);

        return $devolucion;
    }

    private function solicitarReembolsoSinExistencias(PagoEnLinea $pago): void
    {
        if ($pago->mp_payment_id === null) {
            throw new \LogicException('El pago aprobado no tiene identificador de Mercado Pago.');
        }

        $respuesta = $this->mercadoPago->reembolsar(
            $pago->mp_order_id,
            $pago->mp_payment_id,
            null,
            $pago->idempotency_key.'-sin-existencias',
        );
        $estado = $respuesta['status'] ?? null;

        if ($estado === 'pending') {
            Log::info('Mercado Pago dejó pendiente el reembolso de un pedido sin existencias.', [
                'pedido_id' => $pago->pagable_id,
            ]);

            return;
        }

        if (! in_array($estado, ['approved', 'refunded'], true)) {
            throw new UnexpectedValueException('Mercado Pago devolvió un estado de reembolso no reconocido.');
        }

        $pagoActualizado = DB::transaction(function () use ($pago): PagoEnLinea {
            $pagoBloqueado = PagoEnLinea::query()
                ->whereKey($pago->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $pagoBloqueado->forceFill([
                'estado_mp' => 'refunded',
                'reembolsado_at' => $pagoBloqueado->reembolsado_at ?? now(),
            ])->save();

            return $pagoBloqueado;
        }, attempts: 3);

        $this->reembolsado($pagoActualizado);
    }
}
