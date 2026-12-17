<?php

namespace App\Console\Commands;

use App\Services\DatosDemostracionService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use RuntimeException;

#[Signature('datos-demostracion:cargar
    {--force : Obligatoria en producción para permitir la carga}')]
#[Description('Agrega datos de demostración realistas (agenda, expedientes, inventario, cajas y ventas) sin crear usuarios ni modificar registros existentes')]
class CargarDatosDemostracion extends Command
{
    public function handle(DatosDemostracionService $datosDemostracionService): int
    {
        if ($datosDemostracionService->yaCargados()) {
            $this->info('Los datos de demostración ya estaban cargados; no se creó nada.');

            return self::SUCCESS;
        }

        if (! $this->autorizadoEnProduccion()) {
            return self::FAILURE;
        }

        try {
            $resumen = $datosDemostracionService->cargar();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (ValidationException $exception) {
            $this->error('No se pudo registrar la demostración: '.collect($exception->errors())->flatten()->first());

            return self::FAILURE;
        }

        if ($resumen === null) {
            $this->info('Los datos de demostración ya estaban cargados; no se creó nada.');

            return self::SUCCESS;
        }

        $this->table(['Concepto', 'Creados'], collect($resumen)
            ->map(fn (int $cantidad, string $concepto): array => [str_replace('_', ' ', $concepto), $cantidad])
            ->values()
            ->all());
        $this->line('No se crearon usuarios, no quedó ninguna caja abierta y no se enviaron correos.');

        return self::SUCCESS;
    }

    /**
     * En producción exige `--force` y una confirmación interactiva; con
     * `--no-interaction` la confirmación se rechaza.
     */
    private function autorizadoEnProduccion(): bool
    {
        if (! $this->laravel->isProduction()) {
            return true;
        }

        if (! $this->option('force')) {
            $this->error('En producción, la carga de datos de demostración requiere la opción --force.');

            return false;
        }

        if (! $this->confirm('Se agregarán en PRODUCCIÓN propietarios, mascotas, citas, expedientes, compras, cajas y ventas de demostración. ¿Deseas continuar?')) {
            $this->error('Operación cancelada; no se cargaron datos.');

            return false;
        }

        return true;
    }
}
