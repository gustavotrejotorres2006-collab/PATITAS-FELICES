<?php

namespace App\Console\Commands;

use App\Services\DatosEjemploService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

#[Signature('datos-ejemplo:cargar
    {--salida= : Ruta para guardar las credenciales generadas}
    {--force : Obligatoria en producción para permitir la carga}')]
#[Description('Carga datos ficticios de la clínica y guarda las credenciales en un archivo')]
class CargarDatosEjemplo extends Command
{
    public function handle(DatosEjemploService $datosEjemploService): int
    {
        if (! $this->autorizadoEnProduccion()) {
            return self::FAILURE;
        }

        if ($datosEjemploService->hayDatosCargados()) {
            $this->info('Los datos de ejemplo ya están cargados; no se crearon duplicados.');

            return self::SUCCESS;
        }

        $rutaSalida = trim((string) $this->option('salida'));

        if ($rutaSalida === '') {
            $this->error('Indica la ruta de salida con --salida=RUTA.');

            return self::FAILURE;
        }

        try {
            $resumen = $datosEjemploService->cargar($rutaSalida);
        } catch (InvalidArgumentException|LogicException|RuntimeException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        if ($resumen === null) {
            $this->info('Los datos de ejemplo ya están cargados; no se crearon duplicados.');

            return self::SUCCESS;
        }

        $this->info(sprintf(
            'Se cargaron %d usuarios, %d propietarios, %d mascotas, %d citas, %d servicios, %d productos, %d ventas y %d devoluciones.',
            $resumen['usuarios'],
            $resumen['propietarios'],
            $resumen['mascotas'],
            $resumen['citas'],
            $resumen['servicios'],
            $resumen['productos'],
            $resumen['ventas'],
            $resumen['devoluciones'],
        ));
        $this->line('Las credenciales se guardaron en: '.$rutaSalida);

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
            $this->error('En producción, la carga de datos de ejemplo requiere la opción --force.');

            return false;
        }

        if (! $this->confirm('Se crearán cuentas, clientes, ventas y productos de ejemplo en la base de PRODUCCIÓN. ¿Deseas continuar?')) {
            $this->error('Operación cancelada; no se cargaron datos de ejemplo.');

            return false;
        }

        return true;
    }
}
