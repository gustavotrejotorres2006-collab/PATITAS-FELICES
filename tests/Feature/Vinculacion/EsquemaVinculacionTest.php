<?php

/**
 * Verifica el esquema de `vinculaciones_propietario`, la integridad referencial
 * restrictiva que protege la bitácora y el comportamiento del modelo y su factory.
 */

use App\Models\VinculacionPropietario;
use Database\Factories\VinculacionPropietarioFactory;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('crea la tabla con todas las columnas de auditoría', function (): void {
    expect(Schema::hasColumns('vinculaciones_propietario', [
        'id', 'propietario_id', 'user_id', 'estado', 'metodo_verificacion', 'evidencia',
        'solicitada_por', 'verificada_por', 'vinculada_at', 'revertida_por', 'revertida_at',
        'motivo_reversion', 'snapshot', 'created_at', 'updated_at',
    ]))->toBeTrue();
});

it('indexa las búsquedas por propietario y por cuenta según el estado', function (): void {
    $indices = collect(Schema::getIndexes('vinculaciones_propietario'))->keyBy('name');

    expect($indices['vinc_prop_propietario_estado_index']['columns'])->toBe(['propietario_id', 'estado'])
        ->and($indices['vinc_prop_user_estado_index']['columns'])->toBe(['user_id', 'estado']);
});

it('registra una solicitud pendiente por defecto', function (): void {
    $vinculacion = VinculacionPropietarioFactory::new()->create()->fresh();

    expect($vinculacion->estado)->toBe(VinculacionPropietario::ESTADO_PENDIENTE)
        ->and($vinculacion->metodo_verificacion)->toBe(VinculacionPropietario::METODO_CORREO_COINCIDENTE);
});

it('impide eliminar físicamente un propietario con vinculaciones', function (): void {
    $vinculacion = VinculacionPropietarioFactory::new()->create();

    expect(fn () => $vinculacion->propietario->forceDeleteQuietly())->toThrow(QueryException::class);

    $this->assertModelExists($vinculacion->propietario);
});

it('detiene en el modelo la eliminación definitiva de un propietario con vinculaciones', function (): void {
    $vinculacion = VinculacionPropietarioFactory::new()->create();

    expect(fn () => $vinculacion->propietario->forceDelete())->toThrow(ValidationException::class);

    $this->assertModelExists($vinculacion->propietario);
});

it('impide eliminar usuarios referenciados por la bitácora', function (string $relacion): void {
    $vinculacion = VinculacionPropietarioFactory::new()->revertida()->create();
    $usuario = $vinculacion->{$relacion};

    expect(fn () => $usuario->delete())->toThrow(QueryException::class);

    $this->assertModelExists($usuario);
})->with(['cuenta', 'solicitante', 'verificador', 'revertidor']);

it('convierte el snapshot a arreglo y las fechas a Carbon', function (): void {
    $snapshot = ['mascota_ids' => [3, 7], 'mascotas_activas' => 2];

    $vinculacion = VinculacionPropietarioFactory::new()->revertida()->create(['snapshot' => $snapshot])->fresh();

    expect($vinculacion->snapshot)->toBe($snapshot)
        ->and($vinculacion->vinculada_at)->toBeInstanceOf(Carbon::class)
        ->and($vinculacion->revertida_at)->toBeInstanceOf(Carbon::class);
});

it('filtra solo las vinculaciones activas', function (): void {
    $activa = VinculacionPropietarioFactory::new()->activa()->create();
    VinculacionPropietarioFactory::new()->create();
    VinculacionPropietarioFactory::new()->revertida()->create();

    expect(VinculacionPropietario::query()->activa()->pluck('id')->all())->toBe([$activa->id]);
});

it('registra la verificación presencial con evidencia resumida', function (): void {
    $vinculacion = VinculacionPropietarioFactory::new()->presencial()->create();

    expect($vinculacion->metodo_verificacion)->toBe(VinculacionPropietario::METODO_PRESENCIAL)
        ->and($vinculacion->evidencia)->not->toBeEmpty();
});
