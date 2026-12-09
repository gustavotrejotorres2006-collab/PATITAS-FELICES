<?php

use App\Models\Auditoria;
use App\Services\AuditoriaService;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('no registra la columna derivada telefono_normalizado como campo editado', function (): void {
    $propietario = PropietarioFactory::new()->create(['telefono' => '5551001001']);

    $propietario->update(['nombre' => 'Lucía', 'telefono' => '5552223333']);

    $auditoria = (new AuditoriaService)->registrarEdicion(
        'propietario.actualizado', 'propietario', $propietario, null, null, null,
    );

    expect($auditoria)->toBeInstanceOf(Auditoria::class)
        ->and($auditoria->datos_nuevos['campos'])->toBe(['nombre', 'telefono']);
});

it('no registra auditoría cuando solo cambió una columna derivada', function (): void {
    $propietario = PropietarioFactory::new()->create(['telefono' => '5551001001']);

    $propietario->forceFill(['telefono_normalizado' => '0000000000'])->save();

    $auditoria = (new AuditoriaService)->registrarEdicion(
        'propietario.actualizado', 'propietario', $propietario, null, null, null,
    );

    expect($auditoria)->toBeNull()
        ->and(Auditoria::query()->count())->toBe(0);
});
