<?php

/**
 * Catálogo de vacunas: el Administrador edita el intervalo de refuerzo
 * (`intervalo_refuerzo_dias`); los demás roles no acceden.
 */

use App\Models\Auditoria;
use App\Models\CatalogoVacuna;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

function catalogoVacuna(?int $intervalo = 365): CatalogoVacuna
{
    return CatalogoVacuna::query()->create([
        'nombre' => 'Rabia',
        'especie' => 'Perro',
        'activo' => true,
        'intervalo_refuerzo_dias' => $intervalo,
    ]);
}

it('lista las vacunas y actualiza el intervalo con auditoría', function (): void {
    $admin = UserFactory::new()->administrador()->create();
    $vacuna = catalogoVacuna();

    $this->actingAs($admin)
        ->get(route('portal.vacunas.index'))
        ->assertOk()
        ->assertSee('Rabia')
        ->assertSee('value="365"', false);

    $this->actingAs($admin)
        ->patch(route('portal.vacunas.update', $vacuna), ['intervalo_refuerzo_dias' => '180'])
        ->assertRedirect(route('portal.vacunas.index'))
        ->assertSessionHas('success');

    expect($vacuna->fresh()->intervalo_refuerzo_dias)->toBe(180)
        ->and(Auditoria::query()->where('accion', 'vacuna_actualizada')->sole()->datos_nuevos)
        ->toMatchArray(['intervalo_refuerzo_dias' => 180]);
});

it('permite quitar el refuerzo dejando el campo vacío', function (): void {
    $vacuna = catalogoVacuna();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->patch(route('portal.vacunas.update', $vacuna), ['intervalo_refuerzo_dias' => ''])
        ->assertSessionHasNoErrors();

    expect($vacuna->fresh()->intervalo_refuerzo_dias)->toBeNull();
});

it('valida el intervalo', function (string $valor): void {
    $vacuna = catalogoVacuna();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->patch(route('portal.vacunas.update', $vacuna), ['intervalo_refuerzo_dias' => $valor])
        ->assertSessionHasErrorsIn('vacuna'.$vacuna->id, 'intervalo_refuerzo_dias');

    expect($vacuna->fresh()->intervalo_refuerzo_dias)->toBe(365);
})->with(['cero' => '0', 'decimal' => '1.5', 'excesivo' => '3651', 'texto' => 'anual']);

it('niega el catálogo a los roles que no son Administrador', function (string $rol): void {
    $usuario = UserFactory::new()->conRol($rol)->create();
    $vacuna = catalogoVacuna();

    $this->actingAs($usuario)->get(route('portal.vacunas.index'))->assertForbidden();
    $this->actingAs($usuario)->patch(route('portal.vacunas.update', $vacuna), ['intervalo_refuerzo_dias' => '1'])->assertForbidden();
})->with(['Recepcionista', 'Veterinario']);
