<?php

namespace Tests\Feature;

use App\Models\Profesional;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthenticatedSessionTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_available_to_guests(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Iniciar sesión')
            ->assertSee('Correo electrónico')
            ->assertSee('Contraseña');
    }

    /**
     * La pantalla de acceso activa la View Transition entre documentos y decide su
     * entrada con un script en línea que lleva el nonce de la CSP.
     */
    public function test_login_page_opts_into_view_transitions_with_a_nonced_script(): void
    {
        $respuesta = $this->get(route('login'))->assertOk();

        preg_match("/'nonce-([A-Za-z0-9]+)'/", (string) $respuesta->headers->get('Content-Security-Policy'), $nonce);
        preg_match('/<script\b([^>]*)>(?:(?!<\/script>).)*?acceso-previo/s', $respuesta->getContent(), $scriptDeAcceso);

        $this->assertStringContainsString('@view-transition', $respuesta->getContent());
        $this->assertStringContainsString('data-acceso-tarjeta', $respuesta->getContent());
        $this->assertNotEmpty($scriptDeAcceso);
        $this->assertStringContainsString('nonce="'.$nonce[1].'"', $scriptDeAcceso[1]);
    }

    public function test_active_administrator_can_log_in_and_view_the_portal(): void
    {
        $administrator = $this->createAdministrator();

        $this->post(route('login.store'), [
            'email' => $administrator->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('portal.dashboard'));

        $this->assertAuthenticatedAs($administrator);
        $this->get(route('portal.dashboard'))
            ->assertOk()
            ->assertSee('Resumen del portal');
    }

    public function test_active_receptionist_is_redirected_to_the_appointment_agenda_after_login(): void
    {
        $role = Role::query()->create(['nombre' => 'Recepcionista']);
        $receptionist = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'email' => $receptionist->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('portal.citas.index'));

        $this->assertAuthenticatedAs($receptionist);
        $this->get(route('portal.citas.index'))->assertOk();
    }

    public function test_active_veterinarian_is_redirected_to_their_clinical_agenda_after_login(): void
    {
        $role = Role::query()->create(['nombre' => 'Veterinario']);
        $veterinarian = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
            'password' => 'password',
        ]);
        Profesional::query()->create([
            'user_id' => $veterinarian->id,
            'nombre' => $veterinarian->name,
            'estado' => 'activo',
        ]);

        $this->post(route('login.store'), [
            'email' => $veterinarian->email,
            'password' => 'password',
        ])
            ->assertRedirect(route('portal.atenciones.index'));

        $this->assertAuthenticatedAs($veterinarian);
    }

    public function test_invalid_credentials_return_a_login_error(): void
    {
        $administrator = $this->createAdministrator();

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $administrator->email,
                'password' => 'incorrecta',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_inactive_user_cannot_log_in(): void
    {
        $administrator = $this->createAdministrator(['estado' => 'inactivo']);

        $this->from(route('login'))
            ->post(route('login.store'), [
                'email' => $administrator->email,
                'password' => 'password',
            ])
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_dashboard_redirects_guests_to_login(): void
    {
        $this->get(route('portal.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_dashboard_forbids_users_without_the_administrator_role(): void
    {
        $role = Role::query()->create(['nombre' => 'Recepcionista']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
        ]);

        $this->actingAs($user)
            ->get(route('portal.dashboard'))
            ->assertForbidden();
    }

    public function test_dashboard_forbids_users_with_an_inactive_role(): void
    {
        $role = Role::query()->create([
            'nombre' => 'Administrador',
            'activo' => false,
        ]);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
        ]);

        $this->actingAs($user)
            ->get(route('portal.dashboard'))
            ->assertForbidden();
    }

    public function test_logout_ends_the_session_and_redirects_home(): void
    {
        $administrator = $this->createAdministrator();

        $this->actingAs($administrator)
            ->post(route('logout'))
            ->assertRedirect(route('home'));

        $this->assertGuest();
        $this->get(route('portal.dashboard'))
            ->assertRedirect(route('login'));
    }

    public function test_login_is_rate_limited_by_email_and_ip(): void
    {
        $credentials = [
            'email' => 'limit@patitasfelices.test',
            'password' => 'incorrecta',
        ];

        foreach (range(1, 5) as $attempt) {
            $this->from(route('login'))
                ->post(route('login.store'), $credentials)
                ->assertRedirect(route('login'));
        }

        $this->from(route('login'))
            ->post(route('login.store'), $credentials)
            ->assertTooManyRequests();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function test_authenticated_administrator_visiting_login_is_redirected_to_the_dashboard(): void
    {
        $administrator = $this->createAdministrator();

        $this->actingAs($administrator)
            ->get(route('login'))
            ->assertRedirect(route('portal.dashboard'));

        $this->get(route('portal.dashboard'))->assertOk();
    }

    public function test_authenticated_receptionist_visiting_login_is_redirected_to_the_appointment_agenda(): void
    {
        $role = Role::query()->create(['nombre' => 'Recepcionista']);
        $receptionist = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
        ]);

        $this->actingAs($receptionist)
            ->get(route('login'))
            ->assertRedirect(route('portal.citas.index'));

        $this->get(route('portal.citas.index'))->assertOk();
    }

    public function test_authenticated_veterinarian_visiting_login_is_redirected_to_the_clinical_agenda(): void
    {
        $role = Role::query()->create(['nombre' => 'Veterinario']);
        $veterinarian = User::factory()->create([
            'role_id' => $role->id,
            'estado' => 'activo',
        ]);
        Profesional::query()->create([
            'user_id' => $veterinarian->id,
            'nombre' => $veterinarian->name,
            'estado' => 'activo',
        ]);

        $this->actingAs($veterinarian)
            ->get(route('login'))
            ->assertRedirect(route('portal.atenciones.index'));

        $this->get(route('portal.atenciones.index'))->assertOk();
    }

    private function createAdministrator(array $attributes = []): User
    {
        $role = Role::query()->create(['nombre' => 'Administrador']);

        return User::factory()->create(array_merge([
            'role_id' => $role->id,
            'estado' => 'activo',
            'password' => 'password',
        ], $attributes));
    }
}
