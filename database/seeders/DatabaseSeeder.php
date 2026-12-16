<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Prepara una base nueva con los catálogos de la clínica. Los datos de
     * ejemplo se cargan aparte con `datos-ejemplo:cargar`.
     */
    public function run(): void
    {
        $this->call(CatalogoInicialSeeder::class);
    }
}
