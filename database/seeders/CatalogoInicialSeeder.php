<?php

namespace Database\Seeders;

use App\Services\CatalogoInicialService;
use Illuminate\Database\Seeder;

/**
 * Carga el catálogo inicial y los catálogos de clasificación (especies,
 * razas, especialidades, marcas, grupos de categorías y atributos de
 * productos) con el mismo servicio idempotente que usa
 * `catalogo-inicial:cargar`, para preparar una base nueva con `db:seed`.
 */
class CatalogoInicialSeeder extends Seeder
{
    public function run(CatalogoInicialService $catalogoInicialService): void
    {
        $catalogoInicialService->cargar();
    }
}
