<?php

namespace App\Console\Commands;

use App\Services\PedidoService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('pagos:liberar-vencidas')]
#[Description('Libera las reservas de pedidos cuya ventana de pago venció')]
class LiberarReservasVencidas extends Command
{
    public function handle(PedidoService $pedidoService): int
    {
        $liberados = $pedidoService->liberarReservasVencidas();
        $this->info("Se liberaron {$liberados} reservas vencidas.");

        return self::SUCCESS;
    }
}
