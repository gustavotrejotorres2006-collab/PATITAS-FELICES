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
#[Description('Agrega los datos de demostración y su complemento que falten (agenda, expedientes, inventario, cajas, ventas y devoluciones) sin crear usuarios ni modificar registros existentes')]
class CargarDatosDemostracion extends Command
{
    public function handle(DatosDemostracionService $datosDemostracionService): int
    {
        $faltaCarga = ! $datosDemostracionService->yaCargados();
        $faltaComplemento = ! $datosDemostracionService->complementoCargado();

        if (! $faltaCarga && ! $faltaComplemento) {
            $this->info('Los datos de demostración y su complemento ya estaban cargados; no se creó nada.');

            return self::SUCCESS;
        }

        if (! $this->autorizadoEnProduccion($faltaCarga)) {
            return self::FAILURE;
        }

        try {
            if ($faltaCarga) {
                $this->mostrarResumen('Carga de demostración', $datosDemostracionService->cargar() ?? []);
            }

            $this->mostrarResumen('Complemento (alergias, desparasitaciones, bloqueos, movimientos de caja y devoluciones)', $datosDemostracionService->completar() ?? []);
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        } catch (ValidationException $exception) {
            $this->error('No se pudo registrar la demostración: '.collect($exception->errors())->flatten()->first());

            return self::FAILURE;
        }

        $this->line('No se crearon usuarios, no quedó ninguna caja abierta nueva y no se enviaron correos.');

        return self::SUCCESS;
    }

    /**
     * @param  array<string, int>  $resumen
     */
    private function mostrarResumen(string $titulo, array $resumen): void
    {
        if ($resumen === []) {
            return;
        }

        $this->info($titulo);
        $this->table(['Concepto', 'Creados'], collect($resumen)
            ->map(fn (int $cantidad, string $concepto): array => [str_replace('_', ' ', $concepto), $cantidad])
            ->values()
            ->all());
    }

    /**
     * En producción exige `--force` y una confirmación interactiva; con
     * `--no-interaction` la confirmación se rechaza.
     */
    private function autorizadoEnProduccion(bool $faltaCarga): bool
    {
        if (! $this->laravel->isProduction()) {
            return true;
        }

        if (! $this->option('force')) {
            $this->error('En producción, la carga de datos de demostración requiere la opción --force.');

            return false;
        }

        $pregunta = $faltaCarga
            ? 'Se agregarán en PRODUCCIÓN propietarios, mascotas, citas, expedientes, compras, cajas y ventas de demostración. ¿Deseas continuar?'
            : 'Se agregará en PRODUCCIÓN el complemento de la demostración (alergias, desparasitaciones, bloqueos, un día de caja y una devolución). ¿Deseas continuar?';

        if (! $this->confirm($pregunta)) {
            $this->error('Operación cancelada; no se cargaron datos.');

            return false;
        }

        return true;
    }
}
