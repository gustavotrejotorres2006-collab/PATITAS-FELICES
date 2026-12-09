<?php

/**
 * Protección del historial de un propietario frente al borrado definitivo.
 *
 * - `PropietarioService::eliminarDefinitivamente()` rechaza con un mensaje claro
 *   a un propietario con mascotas vinculadas (incluidas las dadas de baja),
 *   citas, atenciones, ventas, cirugías o cuenta vinculada, y no audita nada.
 * - El evento `forceDeleting` del modelo aplica la misma regla a un
 *   `forceDelete()` directo, también sobre un propietario ya dado de baja.
 * - Un propietario sin historial sí se elimina y la auditoría guarda solo su código.
 * - El borrado lógico (`delete()`) no cambia.
 */

use App\Models\Auditoria;
use App\Models\Propietario;
use App\Models\Venta;
use App\Services\PropietarioService;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Registra en el propietario un elemento de historial del tipo indicado. Las
 * citas, atenciones, ventas y cirugías se asocian a mascotas de otro
 * propietario para que cada caso compruebe un único motivo.
 */
function eliminacionPropietarioRegistrarHistorial(string $tipo, Propietario $propietario): void
{
    match ($tipo) {
        'mascotas vinculadas' => $propietario->mascotas()->attach(
            PropietarioFactory::new()->conMascotas()->create()->mascotas()->sole()->id,
            ['es_principal' => false, 'estado' => 'inactivo'],
        ),
        'mascota dada de baja' => tap(
            PropietarioFactory::new()->conMascotas()->create()->mascotas()->sole(),
            function ($mascota) use ($propietario): void {
                $propietario->mascotas()->attach($mascota->id, ['es_principal' => false, 'estado' => 'activo']);
                $mascota->delete();
            },
        ),
        'citas' => CitaFactory::new()->create(['propietario_id' => $propietario->id]),
        'atenciones' => AtencionFactory::new()->sinCita()->create(['propietario_id' => $propietario->id]),
        'ventas' => Venta::query()->create([
            'folio' => 'VEN-ELIMINACION-'.$propietario->id,
            'propietario_id' => $propietario->id,
            'fecha' => now(),
            'subtotal' => 100,
            'total' => 100,
        ]),
        'cirugías' => CirugiaFactory::new()->create(['propietario_id' => $propietario->id]),
        'cuenta de usuario vinculada' => $propietario->forceFill(['user_id' => UserFactory::new()->create()->id])->save(),
        'bitácora de vinculaciones' => VinculacionPropietarioFactory::new()->revertida()->create(['propietario_id' => $propietario->id]),
    };
}

dataset('historial de propietario', [
    'mascotas vinculadas' => ['mascotas vinculadas', 'mascotas vinculadas'],
    'mascota dada de baja' => ['mascota dada de baja', 'mascotas vinculadas'],
    'citas' => ['citas', 'citas'],
    'atenciones' => ['atenciones', 'atenciones'],
    'ventas' => ['ventas', 'ventas'],
    'cirugías' => ['cirugías', 'cirugías'],
    'cuenta de usuario vinculada' => ['cuenta de usuario vinculada', 'cuenta de usuario vinculada'],
    'bitácora de vinculaciones' => ['bitácora de vinculaciones', 'cuenta de usuario vinculada'],
]);

it('rechaza eliminar definitivamente a un propietario con historial', function (string $tipo, string $motivo): void {
    $propietario = PropietarioFactory::new()->create();
    eliminacionPropietarioRegistrarHistorial($tipo, $propietario);

    expect(fn () => app(PropietarioService::class)->eliminarDefinitivamente($propietario->fresh(), UserFactory::new()->create()->id))
        ->toThrow(ValidationException::class, "No se puede eliminar definitivamente al propietario {$propietario->codigo} porque conserva historial ({$motivo})");

    $this->assertModelExists($propietario);
    expect(Auditoria::query()->where('accion', PropietarioService::ACCION_ELIMINADO_DEFINITIVAMENTE)->exists())->toBeFalse();
})->with('historial de propietario');

it('rechaza un forceDelete directo de un propietario dado de baja que conserva ventas', function (): void {
    $propietario = PropietarioFactory::new()->create();
    eliminacionPropietarioRegistrarHistorial('ventas', $propietario);
    $propietario->delete();

    expect(fn () => Propietario::withTrashed()->findOrFail($propietario->id)->forceDelete())
        ->toThrow(ValidationException::class, 'conserva historial (ventas)');

    $this->assertSoftDeleted($propietario);
    expect(Venta::query()->sole()->propietario_id)->toBe($propietario->id);
});

it('elimina definitivamente a un propietario sin historial y audita solo su código', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $propietario = PropietarioFactory::new()->create();

    app(PropietarioService::class)->eliminarDefinitivamente($propietario, $administrador->id, '127.0.0.1', 'Pest');

    $this->assertModelMissing($propietario);
    expect(Auditoria::query()->sole()->only(['user_id', 'accion', 'entidad', 'entidad_id', 'datos_anteriores', 'datos_nuevos']))->toBe([
        'user_id' => $administrador->id,
        'accion' => PropietarioService::ACCION_ELIMINADO_DEFINITIVAMENTE,
        'entidad' => 'propietario',
        'entidad_id' => $propietario->id,
        'datos_anteriores' => ['codigo' => $propietario->codigo],
        'datos_nuevos' => null,
    ]);
});

it('sigue permitiendo la baja lógica de un propietario con historial', function (): void {
    $propietario = PropietarioFactory::new()->conMascotas()->create();

    $propietario->delete();

    $this->assertSoftDeleted($propietario);
});
