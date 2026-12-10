<?php

namespace App\Console\Commands;

use App\Services\DatosEjemploService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use LogicException;

#[Signature('datos-ejemplo:borrar')]
#[Description('Borra únicamente los registros identificados como datos de ejemplo')]
class BorrarDatosEjemplo extends Command
{
    public function handle(DatosEjemploService $datosEjemploService): int
    {
        try {
            $cantidad = $datosEjemploService->borrar();
        } catch (LogicException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($cantidad === 0) {
            $this->info('No hay datos de ejemplo para borrar.');

            return self::SUCCESS;
        }

        $this->info(sprintf('Se borraron %d registros marcados como datos de ejemplo.', $cantidad));

        return self::SUCCESS;
    }
}
