<?php

/**
 * Migración que convierte la cuenta principal existente en Superadministrador.
 *
 * - Promueve al Administrador activo más antiguo si no hay Superadministrador.
 * - No hace nada si ya existe uno o si no hay Administradores activos.
 * - `down()` devuelve la cuenta al rol Administrador y elimina el rol.
 */

use App\Models\Role;
use App\Models\User;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Instancia de la migración de promoción.
 */
function promocionMigracion(): object
{
    return require database_path('migrations/2026_12_07_192045_promote_main_account_to_superadministrador.php');
}

it('convierte en Superadministrador al Administrador activo más antiguo', function (): void {
    $inactivo = UserFactory::new()->administrador()->inactivo()->create();
    $principal = UserFactory::new()->administrador()->create();
    $otro = UserFactory::new()->administrador()->create();

    promocionMigracion()->up();

    expect($principal->refresh()->esSuperadministrador())->toBeTrue()
        ->and($otro->refresh()->esSuperadministrador())->toBeFalse()
        ->and($inactivo->refresh()->esSuperadministrador())->toBeFalse()
        ->and(User::query()->whereHas('role', fn ($rol) => $rol->where('nombre', 'Superadministrador'))->count())->toBe(1);
});

it('no promueve a nadie si ya existe un Superadministrador o no hay Administradores activos', function (): void {
    $existente = UserFactory::new()->superadministrador()->create();
    $administrador = UserFactory::new()->administrador()->create();

    promocionMigracion()->up();

    expect($administrador->refresh()->esSuperadministrador())->toBeFalse()
        ->and($existente->refresh()->esSuperadministrador())->toBeTrue();
});

it('revierte la cuenta al rol Administrador y elimina el rol Superadministrador', function (): void {
    $principal = UserFactory::new()->administrador()->create();
    $migracion = promocionMigracion();

    $migracion->up();
    $migracion->down();

    expect($principal->refresh()->load('role')->role->nombre)->toBe('Administrador')
        ->and(Role::query()->where('nombre', 'Superadministrador')->exists())->toBeFalse();
});
