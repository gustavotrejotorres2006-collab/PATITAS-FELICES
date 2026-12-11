<?php

namespace App\Console\Commands;

use App\Services\DatosEjemploService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use LogicException;

#[Signature('datos-ejemplo:borrar
    {--force : Obligatoria en producción para permitir el borrado}')]
#[Description('Borra únicamente los registros identificados como datos de ejemplo')]
class BorrarDatosEjemplo extends Command
{
    public function handle(DatosEjemploService $datosEjemploService): int
    {
        if (! $this->autorizadoEnProduccion()) {
            return self::FAILURE;
        }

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

    /**
     * En producción exige `--force` y una confirmación interactiva; con
     * `--no-interaction` la confirmación se rechaza. Fuera de producción no
     * pide nada.
     */
    private function autorizadoEnProduccion(): bool
    {
        if (! $this->laravel->isProduction()) {
            return true;
        }

        if (! $this->option('force')) {
            $this->error('En producción, el borrado de datos de ejemplo requiere la opción --force.');

            return false;
        }

        if (! $this->confirm('Se borrarán los registros marcados como datos de ejemplo en la base de PRODUCCIÓN. ¿Deseas continuar?')) {
            $this->error('Operación cancelada; no se borraron datos de ejemplo.');

            return false;
        }

        return true;
    }
}
