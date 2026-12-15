<?php

namespace App\Services\Pagos;

use App\Models\AnticipoCita;
use App\Models\PagoEnLinea;
use App\Services\AuditoriaService;
use App\Services\CitaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use LogicException;
use UnexpectedValueException;

class AnticipoCitaPagoProcessor implements ProcesadorPagoEnLinea
{
    public function __construct(
        private CitaService $citaService,
        private MercadoPagoClient $mercadoPago,
        private AuditoriaService $auditoriaService,
    ) {}

    public function tipoPagable(): string
    {
        return (new AnticipoCita)->getMorphClass();
    }

    public function aprobado(PagoEnLinea $pago): void
    {
        $anticipo = AnticipoCita::query()
            ->with('cita')
            ->findOrFail($pago->pagable_id);

        $anticipoIdParaReembolso = DB::transaction(function () use ($anticipo, $pago): ?int {
            $horarioConfirmado = $this->citaService->confirmarPorPago($anticipo->cita);
            $anticipoBloqueado = AnticipoCita::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if (in_array($anticipoBloqueado->estado, ['aplicado', 'reembolsado', 'retenido'], true)) {
                return null;
            }

            if ($anticipoBloqueado->estado !== 'pagado') {
                $anticipoBloqueado->update(['estado' => 'pagado']);
                $this->auditoriaService->registrar(
                    'anticipo_pagado',
                    'anticipo_cita',
                    $anticipoBloqueado->id,
                    ['estado' => 'pendiente'],
                    ['estado' => 'pagado', 'monto' => $anticipoBloqueado->monto],
                    null,
                    null,
                    null,
                );
            }

            if ($horarioConfirmado) {
                return null;
            }

            if ($anticipoBloqueado->reembolso_idempotency_key === null) {
                $anticipoBloqueado->update([
                    'reembolso_idempotency_key' => (string) Str::uuid(),
                    'reembolso_solicitado_at' => now(),
                ]);
            }

            return (int) $anticipoBloqueado->getKey();
        }, attempts: 3);

        if ($anticipoIdParaReembolso !== null) {
            $this->solicitarReembolso($anticipoIdParaReembolso);
        }
    }

    public function rechazado(PagoEnLinea $pago): void
    {
        $anticipo = AnticipoCita::query()
            ->with('cita')
            ->findOrFail($pago->pagable_id);

        $this->citaService->expirarPorPagoRechazado($anticipo->cita);
    }

    public function reembolsado(PagoEnLinea $pago): void
    {
        DB::transaction(function () use ($pago): void {
            $anticipo = AnticipoCita::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($anticipo->estado === 'reembolsado') {
                return;
            }

            if ($this->anticipoComprometido($anticipo)) {
                $this->auditoriaService->registrar(
                    'anticipo_reembolso_por_conciliar',
                    'anticipo_cita',
                    $anticipo->id,
                    null,
                    [
                        'estado' => $anticipo->estado,
                        'venta_aplicada_id' => $anticipo->venta_aplicada_id,
                        'monto' => $anticipo->monto,
                        'mp_payment_id' => $pago->mp_payment_id,
                        'motivo' => 'Mercado Pago reembolsó un anticipo ya aplicado o retenido.',
                    ],
                    null,
                    null,
                    null,
                );

                return;
            }

            $estadoAnterior = $anticipo->estado;
            $anticipo->update(['estado' => 'reembolsado']);

            $this->auditoriaService->registrar(
                'anticipo_reembolsado',
                'anticipo_cita',
                $anticipo->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'reembolsado', 'monto' => $anticipo->monto],
                null,
                null,
                null,
            );
        }, attempts: 3);
    }

    /**
     * Registra el contracargo para conciliación sin modificar el anticipo ni
     * la cita: la clínica decide cómo recuperar el importe.
     */
    public function contracargo(PagoEnLinea $pago): void
    {
        DB::transaction(function () use ($pago): void {
            $anticipo = AnticipoCita::query()
                ->whereKey($pago->pagable_id)
                ->lockForUpdate()
                ->firstOrFail();

            $this->auditoriaService->registrar(
                'anticipo_contracargo',
                'anticipo_cita',
                $anticipo->id,
                null,
                [
                    'estado' => $anticipo->estado,
                    'venta_aplicada_id' => $anticipo->venta_aplicada_id,
                    'monto' => $anticipo->monto,
                    'mp_payment_id' => $pago->mp_payment_id,
                ],
                null,
                null,
                null,
            );
        }, attempts: 3);
    }

    /**
     * Indica si el anticipo ya se aplicó a una venta o quedó retenido por la
     * clínica: en ambos casos un reembolso externo no debe liberarlo.
     */
    private function anticipoComprometido(AnticipoCita $anticipo): bool
    {
        return $anticipo->venta_aplicada_id !== null
            || in_array($anticipo->estado, ['aplicado', 'retenido'], true);
    }

    /**
     * Llama a Mercado Pago cuando no hay ninguna transacción ni bloqueo activo.
     */
    public function solicitarReembolso(int $anticipoId): void
    {
        $datos = DB::transaction(function () use ($anticipoId): ?array {
            $anticipo = AnticipoCita::query()
                ->whereKey($anticipoId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($anticipo->estado === 'reembolsado') {
                return null;
            }

            if ($anticipo->estado !== 'pagado') {
                throw new LogicException('Solo se puede reembolsar un anticipo pagado.');
            }

            if ($anticipo->reembolso_idempotency_key === null) {
                $anticipo->update([
                    'reembolso_idempotency_key' => (string) Str::uuid(),
                    'reembolso_solicitado_at' => now(),
                ]);
            }

            $pago = $anticipo->pagoEnLinea()->firstOrFail();

            if ($pago->mp_payment_id === null) {
                throw new LogicException('El anticipo pagado no tiene identificador de Mercado Pago.');
            }

            return [
                'anticipo_id' => (int) $anticipo->getKey(),
                'order_id' => $pago->mp_order_id,
                'payment_id' => $pago->mp_payment_id,
                'idempotency_key' => $anticipo->reembolso_idempotency_key,
            ];
        }, attempts: 3);

        if ($datos === null) {
            return;
        }

        $respuesta = $this->mercadoPago->reembolsar(
            $datos['order_id'],
            $datos['payment_id'],
            null,
            $datos['idempotency_key'],
        );
        $estado = $respuesta['status'] ?? null;

        if (in_array($estado, ['approved', 'refunded'], true)) {
            $this->marcarReembolsado($datos['anticipo_id']);

            return;
        }

        if ($estado === 'pending') {
            Log::info('Mercado Pago dejó pendiente el reembolso del anticipo.', [
                'anticipo_cita_id' => $datos['anticipo_id'],
            ]);

            return;
        }

        throw new UnexpectedValueException('Mercado Pago devolvió un estado de reembolso no reconocido.');
    }

    private function marcarReembolsado(int $anticipoId): void
    {
        DB::transaction(function () use ($anticipoId): void {
            $anticipo = AnticipoCita::query()
                ->whereKey($anticipoId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($anticipo->estado === 'reembolsado') {
                return;
            }

            $estadoAnterior = $anticipo->estado;
            $anticipo->update(['estado' => 'reembolsado']);

            $pago = $anticipo->pagoEnLinea()->lockForUpdate()->firstOrFail();
            $pago->forceFill([
                'estado_mp' => 'refunded',
                'reembolsado_at' => $pago->reembolsado_at ?? now(),
            ])->save();

            $this->auditoriaService->registrar(
                'anticipo_reembolsado',
                'anticipo_cita',
                $anticipo->id,
                ['estado' => $estadoAnterior],
                ['estado' => 'reembolsado', 'monto' => $anticipo->monto],
                null,
                null,
                null,
            );
        }, attempts: 3);
    }
}
