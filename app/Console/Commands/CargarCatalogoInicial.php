<?php

namespace App\Console\Commands;

use App\Services\CatalogoInicialService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('catalogo-inicial:cargar
    {--force : Obligatoria en producción para permitir la carga}')]
#[Description('Crea las categorías, servicios y productos de tienda del catálogo inicial que falten')]
class CargarCatalogoInicial extends Command
{
    public function handle(CatalogoInicialService $catalogoInicialService): int
    {
        if (! $this->autorizadoEnProduccion()) {
            return self::FAILURE;
        }

        try {
            $resumen = $catalogoInicialService->cargar();
        } catch (RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if (array_sum($resumen) === 0) {
            $this->info('El catálogo inicial ya estaba completo; no se creó nada.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Se crearon %d categorías de servicio, %d servicios, %d categorías de producto y %d productos (%d con fotografía).',
            $resumen['categorias_servicio'],
            $resumen['servicios'],
            $resumen['categorias_productos'],
            $resumen['productos'],
            $resumen['fotos'],
        ));
        $this->line('Los precios son de referencia: ajústalos desde el portal. Los productos se publican sin existencias.');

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
            $this->error('En producción, la carga del catálogo inicial requiere la opción --force.');

            return false;
        }

        if (! $this->confirm('Se crearán en PRODUCCIÓN las categorías, servicios y productos del catálogo inicial que falten. ¿Deseas continuar?')) {
            $this->error('Operación cancelada; no se cargó el catálogo.');

            return false;
        }

        return true;
    }
}
