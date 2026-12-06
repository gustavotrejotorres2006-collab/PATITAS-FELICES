<?php

namespace Tests\Feature;

use App\Models\Propietario;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class ClientRegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_page_is_available_to_guests(): void
    {
        $this->get(route('register'))
            ->assertOk()
            ->assertSee('Crear cuenta')
            ->assertSee('Nombre completo')
            ->assertSee('Correo electrónico')
            ->assertSee('Registrarse');
    }

    public function test_guest_can_register_as_client_and_access_client_portal(): void
    {
        $response = $this->post(route('register.store'), [
            'name' => 'Mariana Vega',
            'email' => 'mariana@ejemplo.test',
            'telefono' => '5511223344',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
        ]);

        $response->assertRedirect(route('cliente.dashboard'));

        $user = User::query()->where('email', 'mariana@ejemplo.test')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('Cliente', $user->role?->nombre);
        $this->assertTrue(Hash::check('ClaveSegura2026', $user->password));

        $this->assertDatabaseHas('propietarios', [
            'user_id' => $user->id,
            'email' => 'mariana@ejemplo.test',
            'nombre' => 'Mariana',
            'apellido' => 'Vega',
            'estado' => 'activo',
        ]);

        $this->get(route('cliente.dashboard'))
            ->assertOk()
            ->assertSee('Hola, Mariana Vega')
            ->assertSee('Programa de Lealtad');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Mi portal')
            ->assertSee('Cerrar sesión');
    }

    public function test_registration_links_existing_unassigned_owner_with_same_email(): void
    {
        $existingOwner = Propietario::query()->create([
            'codigo' => 'P-EXISTENTE-01',
            'nombre' => 'Carlos',
            'apellido' => 'Rojas',
            'email' => 'carlos.rojas@ejemplo.test',
            'estado' => 'activo',
        ]);

        $this->post(route('register.store'), [
            'name' => 'Carlos Rojas',
            'email' => 'carlos.rojas@ejemplo.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
        ])->assertRedirect(route('cliente.dashboard'));

        $user = User::query()->where('email', 'carlos.rojas@ejemplo.test')->firstOrFail();
        $existingOwner->refresh();

        $this->assertSame($user->id, $existingOwner->user_id);
        $this->assertSame(1, Propietario::query()->where('email', 'carlos.rojas@ejemplo.test')->count());
    }

    public function test_registration_rejects_duplicate_email(): void
    {
        User::factory()->create([
            'email' => 'duplicado@ejemplo.test',
        ]);

        $this->from(route('register'))
            ->post(route('register.store'), [
                'name' => 'Otra Persona',
                'email' => 'duplicado@ejemplo.test',
                'password' => 'ClaveSegura2026',
                'password_confirmation' => 'ClaveSegura2026',
            ])
            ->assertRedirect(route('register'))
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_registered_client_cannot_assign_staff_role_or_access_staff_portal(): void
    {
        $adminRole = Role::query()->create(['nombre' => 'Administrador', 'activo' => true]);

        $this->post(route('register.store'), [
            'name' => 'Cliente Seguro',
            'email' => 'cliente.seguro@ejemplo.test',
            'password' => 'ClaveSegura2026',
            'password_confirmation' => 'ClaveSegura2026',
            'role_id' => $adminRole->id,
        ])->assertRedirect(route('cliente.dashboard'));

        $user = User::query()->where('email', 'cliente.seguro@ejemplo.test')->firstOrFail();

        $this->assertSame('Cliente', $user->role?->nombre);
        $this->get(route('portal.dashboard'))->assertForbidden();
        $this->get(route('portal.citas.index'))->assertForbidden();
    }
}
