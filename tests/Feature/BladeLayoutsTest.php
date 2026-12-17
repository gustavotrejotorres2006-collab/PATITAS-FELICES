<?php

namespace Tests\Feature;

use App\Models\Cita;
use App\Models\Producto;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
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
            ->assertSee('Iniciar sesión')
            ->assertDontSee('Portal del personal')
            ->assertSee('Saltar al contenido')
            ->assertSee('nunito-sans-400-normal');
    }

    public function test_private_dashboard_renders_the_portal_layout(): void
    {
        $this->view('portal.dashboard', $this->datosDelResumen())
            ->assertSee('Resumen del portal')
            ->assertSee('Navegación del portal')
            ->assertSee('Pacientes activos')
            ->assertDontSee('Cerrar sesión')
            ->assertDontSee('action="'.route('logout').'"', false);
    }

    public function test_main_layouts_initialize_the_theme_before_loading_assets_and_render_the_switch(): void
    {
        Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

        foreach (['layouts.public', 'layouts.portal', 'layouts.cliente'] as $layout) {
            $this->view($layout)
                ->assertSeeInOrder([
                    '<html lang="es" class="dark">',
                    "localStorage.getItem('theme')",
                    'rel="stylesheet"',
                    'role="switch"',
                    'aria-label="Modo oscuro"',
                ], false);
        }
    }

    public function test_authenticated_portal_shows_the_account_and_logout_in_the_sidebar_and_on_mobile(): void
    {
        Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));

        /*
         * Usuario en memoria con su rol precargado: la tarjeta de cuenta solo lee la relación
         * ya cargada, por lo que la vista no necesita base de datos.
         */
        $usuario = User::factory()->make(['name' => 'Marta Gómez']);
        $usuario->setRelation('role', new Role(['nombre' => 'Administrador']));

        $html = (string) $this->actingAs($usuario)
            ->view('portal.dashboard', $this->datosDelResumen())
            ->assertSee('Marta Gómez')
            ->assertSee('Administrador')
            ->assertSee('Cerrar sesión')
            ->assertSee('Salir')
            ->assertSee('aria-label="Salir (cerrar sesión)"', false)
            ->assertDontSee('Cuenta del portal');

        $this->assertSame(2, substr_count($html, 'action="'.route('logout').'"'));
    }

    public function test_portal_sidebar_is_collapsible_and_mobile_has_the_staff_bar_with_the_menu_instead_of_the_cart(): void
    {
        $usuario = User::factory()->make(['name' => 'Marta Gómez']);
        $usuario->setRelation('role', new Role(['nombre' => 'Administrador']));

        $this->actingAs($usuario)
            ->view('portal.dashboard', $this->datosDelResumen())
            ->assertSee('x-data="sidebarPortal"', false)
            ->assertSee('portal-sidebar', false)
            ->assertSee('data-etiqueta="Cerrar sesión"', false)
            ->assertSee('x-data="menuMovil"', false)
            ->assertSee('nav-liquido-vidrio', false)
            ->assertSee('aria-controls="menu-movil"', false)
            ->assertDontSee('Secciones del portal" class="flex gap-2 overflow-x-auto', false)
            ->assertDontSee('href="'.route('cliente.carrito.index').'"', false);
    }

    /**
     * Variables mínimas que `DashboardController` entrega a la vista del resumen.
     *
     * @return array{pacientesActivos: int, citasDeHoy: int, hospitalizados: int, agendaDeHoy: EloquentCollection<int, Cita>, productosCriticos: EloquentCollection<int, Producto>}
     */
    private function datosDelResumen(): array
    {
        return [
            'pacientesActivos' => 0,
            'citasDeHoy' => 0,
            'hospitalizados' => 0,
            'agendaDeHoy' => new EloquentCollection,
            'productosCriticos' => new EloquentCollection,
        ];
    }
}
