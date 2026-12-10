<?php

namespace App\Console\Commands;

use App\Services\CitaService;
use App\Services\PedidoService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Libera las reservas cuya ventana de pago en línea venció: las existencias
 * reservadas por pedidos y los horarios retenidos por citas `pendiente_pago`.
 */
#[Signature('pagos:liberar-vencidas')]
#[Description('Libera las reservas de pedidos y las retenciones de citas cuya ventana de pago venció')]
class LiberarReservasVencidas extends Command
{
    public function handle(PedidoService $pedidoService, CitaService $citaService): int
    {
        $pedidosLiberados = $pedidoService->liberarReservasVencidas();
        $this->info("Se liberaron {$pedidosLiberados} reservas vencidas.");

        $citasLiberadas = $citaService->liberarRetencionesVencidas();
        $this->info("Se liberaron {$citasLiberadas} retenciones de citas vencidas.");

        return self::SUCCESS;
    }
}
