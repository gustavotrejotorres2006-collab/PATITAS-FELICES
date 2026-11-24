<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

class BladeLayoutsTest extends TestCase
{
    public function test_public_home_uses_the_public_site_layout(): void
    {
        /*
         * Un `public/hot` del servidor de desarrollo de Vite cambiaría los nombres de las
         * fuentes por los del servidor: se fuerza el manifest de `public/build`.
         */
        Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

        $this->get('/')
            ->assertOk()
            ->assertSee('Cuidado veterinario')
            ->assertSee('Servicios')
            ->assertSee('Portal del personal')
            ->assertSee('Saltar al contenido')
            ->assertSee('plus-jakarta-sans-400-normal');
    }

    public function test_private_dashboard_renders_the_portal_layout(): void
    {
        $this->view('portal.dashboard', ['productosCriticos' => collect()])
            ->assertSee('Resumen del portal')
            ->assertSee('Navegación del portal')
            ->assertSee('Pacientes registrados')
            ->assertDontSee('Cerrar sesión');
    }
}
