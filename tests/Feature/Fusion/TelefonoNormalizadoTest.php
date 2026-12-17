<?php

/**
 * Teléfono normalizado de los propietarios: lo mantiene el mutator de
 * `Propietario::telefono()` y la migración lo rellena para los registros
 * existentes, incluidos los eliminados lógicamente.
 */

use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('normaliza el teléfono al guardar el propietario', function (?string $telefono, ?string $esperado): void {
    $propietario = PropietarioFactory::new()->create(['telefono' => $telefono]);

    expect($propietario->fresh()->telefono_normalizado)->toBe($esperado);
})->with([
    'con lada y formato' => ['+52 (55) 1234-5678', '5512345678'],
    'diez dígitos' => ['5512345678', '5512345678'],
    'más de diez dígitos' => ['(044) 55-1234-5678', '5512345678'],
    'siete dígitos' => ['123-4567', '1234567'],
    'menos de siete dígitos' => ['12-345', null],
    'sin dígitos' => ['sin teléfono', null],
    'nulo' => [null, null],
]);

it('recalcula el teléfono normalizado al actualizar el teléfono', function (): void {
    $propietario = PropietarioFactory::new()->create(['telefono' => '5512345678']);

    $propietario->update(['telefono' => '+52 81 8765 4321']);
    $trasCambiar = $propietario->fresh()->telefono_normalizado;

    $propietario->update(['telefono' => null]);

    expect($trasCambiar)->toBe('8187654321')
        ->and($propietario->fresh()->telefono_normalizado)->toBeNull();
});

it('rellena el teléfono normalizado de los registros existentes al migrar', function (): void {
    $migracion = require database_path('migrations/2026_12_08_221936_add_telefono_normalizado_to_propietarios_table.php');
    $migracion->down();

    $ids = collect([
        ['codigo' => 'P-1', 'nombre' => 'Con lada', 'telefono' => '+52 (55) 1234-5678', 'deleted_at' => null],
        ['codigo' => 'P-2', 'nombre' => 'Corto', 'telefono' => '12345', 'deleted_at' => null],
        ['codigo' => 'P-3', 'nombre' => 'Sin teléfono', 'telefono' => null, 'deleted_at' => null],
        ['codigo' => 'P-4', 'nombre' => 'Eliminado', 'telefono' => '81-8765-4321', 'deleted_at' => now()],
    ])->mapWithKeys(fn (array $fila): array => [$fila['codigo'] => DB::table('propietarios')->insertGetId($fila)]);

    $migracion->up();

    expect(DB::table('propietarios')->orderBy('id')->pluck('telefono_normalizado', 'id')->all())->toBe([
        $ids['P-1'] => '5512345678',
        $ids['P-2'] => null,
        $ids['P-3'] => null,
        $ids['P-4'] => '8187654321',
    ]);
});
