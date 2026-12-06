<?php

namespace Tests\Feature;

use Tests\TestCase;

class BladeLayoutsTest extends TestCase
{
    public function test_public_home_uses_the_public_site_layout(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('Cuidado veterinario')
            ->assertSee('Servicios')
            ->assertSee('Contactos')
            ->assertSee('Iniciar sesión')
            ->assertSee('Registrarse')
            ->assertDontSee('Portal del personal')
            ->assertSee('Nuestra Meta')
            ->assertSee('Nuestros Servicios')
            ->assertSee('Prioridad en nuestra atención y citas')
            ->assertSee('Nuestros Clientes')
            ->assertDontSee('30%')
            ->assertDontSee('Prioridad 1')
            ->assertSee('5523448965')
            ->assertSee('patitasfelices@gmail.com')
            ->assertSee('clinica-hero.jpg')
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
