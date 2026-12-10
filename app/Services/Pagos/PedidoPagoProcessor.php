<?php

namespace App\Services\Pagos;

use App\Models\LoteInventario;
use App\Models\PagoEnLinea;
use App\Models\Pedido;
use App\Models\PedidoDetalle;
use App\Models\Producto;
use App\Models\User;
use App\Models\Venta;
use App\Services\AuditoriaService;
use App\Services\Dinero;
use App\Services\InventarioService;
use App\Services\VentaService;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

class PedidoPagoProcessor implements ProcesadorPagoEnLinea
{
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
                && $pedido->cancelado_motivo !== 'expirado'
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

            if ($pedido->venta_id !== null) {
                $venta = Venta::query()
                    ->whereKey($pedido->venta_id)
                    ->with(['detalles' => fn (HasMany $query) => $query
                        ->where('tipo', VentaService::TIPO_PRODUCTO)
                        ->orderBy('id')
                        ->with(['lotes' => fn (HasMany $query) => $query->orderBy('id')])])
                    ->firstOrFail();
                $productoIds = $venta->detalles
                    ->pluck('producto_id')
                    ->filter()
                    ->map(fn (mixed $id): int => (int) $id)
                    ->unique()
                    ->sort()
                    ->values();

                Producto::query()
                    ->withTrashed()
                    ->whereKey($productoIds->all())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                foreach ($venta->detalles as $detalle) {
                    foreach ($detalle->lotes as $detalleLote) {
                        $this->inventarioService->reingresarALote(
                            LoteInventario::query()->findOrFail($detalleLote->lote_id),
                            (int) round((float) $detalleLote->cantidad * 1000),
                            $actor,
                            'Reembolso del pedido '.$pedido->folio,
                            Pedido::class,
                            (int) $pedido->getKey(),
                        );
                    }
                }
            }

            $estadoAnterior = $pedido->estado;
            $pedido->update([
                'estado' => Pedido::ESTADO_REEMBOLSADO,
                'reservado_hasta' => null,
            ]);
            $this->auditoriaService->registrar(
                'pedido_reembolsado',
                'pedido',
                $pedido->id,
                ['estado' => $estadoAnterior],
                [
                    'estado' => Pedido::ESTADO_REEMBOLSADO,
                    'total' => Dinero::deCentavos($pago->monto),
                ],
                $actor?->getKey(),
                $ip,
                $userAgent,
            );
        }, attempts: 3);
    }

    private function solicitarReembolsoSinExistencias(PagoEnLinea $pago): void
    {
        if ($pago->mp_payment_id === null) {
            throw new \LogicException('El pago aprobado no tiene identificador de Mercado Pago.');
        }

        $respuesta = $this->mercadoPago->reembolsar(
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

        $pago->forceFill([
            'estado_mp' => 'refunded',
            'reembolsado_at' => $pago->reembolsado_at ?? now(),
        ])->save();

        $this->reembolsado($pago->fresh());
    }
}
