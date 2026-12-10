<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DemoDataSeeder extends Seeder
{
    public function run(): void
    {
        $this->command?->warn('Este seeder ya no carga cuentas ni datos de ejemplo. Usa los comandos datos-ejemplo:cargar y datos-ejemplo:borrar.');
    }
}
