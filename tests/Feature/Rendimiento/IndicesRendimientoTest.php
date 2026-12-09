<?php

/**
 * Índices de rendimiento creados por las migraciones
 * `2026_11_23_115257_add_performance_indexes` y
 * `2026_11_27_143908_add_range_query_indexes_to_citas_and_atenciones`.
 *
 * Verifica, tras migrar la base de pruebas, el nombre y las columnas (en orden)
 * de cada índice, que no sean únicos.
 *
 * `atenciones_cita_id_index` y `notas_clinicas_atencion_version_index` se
 * eliminan en `2026_12_08_220915_drop_redundant_indexes_from_atenciones_and_notas_clinicas`
 * porque los índices únicos de integridad cubren las mismas columnas.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('crea el índice de rendimiento con sus columnas en orden', function (string $tabla, string $nombre, array $columnas): void {
    $indice = collect(Schema::getIndexes($tabla))->firstWhere('name', $nombre);

    expect($indice)->not->toBeNull()
        ->and($indice['columns'])->toBe($columnas)
        ->and($indice['unique'])->toBeFalse();
})->with([
    ['citas', 'citas_inicio_index', ['inicio']],
    ['citas', 'citas_mascota_inicio_index', ['mascota_id', 'inicio']],
    ['atenciones', 'atenciones_mascota_fecha_index', ['mascota_id', 'fecha_atencion']],
    ['atenciones', 'atenciones_estado_profesional_index', ['estado', 'profesional_id']],
    ['cirugias', 'cirugias_estado_programada_index', ['estado', 'programada_at']],
    ['lotes_inventario', 'lotes_inventario_producto_estado_caducidad_index', ['producto_id', 'estado', 'fecha_caducidad']],
    ['mascota_propietario', 'mascota_propietario_propietario_estado_index', ['propietario_id', 'estado']],
    ['bloqueos_agenda', 'bloqueos_agenda_profesional_inicio_index', ['profesional_id', 'inicio']],
    ['citas', 'citas_estado_fin_index', ['estado', 'fin']],
    ['atenciones', 'atenciones_profesional_fecha_index', ['profesional_id', 'fecha_atencion']],
]);

it('elimina el índice redundante y conserva el índice único que lo cubre', function (string $tabla, string $redundante, string $unico, array $columnas): void {
    $indices = collect(Schema::getIndexes($tabla));
    $indiceUnico = $indices->firstWhere('name', $unico);

    expect($indices->firstWhere('name', $redundante))->toBeNull()
        ->and($indiceUnico)->not->toBeNull()
        ->and($indiceUnico['columns'])->toBe($columnas)
        ->and($indiceUnico['unique'])->toBeTrue();
})->with([
    'cita de la atención' => ['atenciones', 'atenciones_cita_id_index', 'atenciones_cita_id_unique', ['cita_id']],
    'versión de la nota clínica' => ['notas_clinicas', 'notas_clinicas_atencion_version_index', 'notas_clinicas_atencion_id_version_unique', ['atencion_id', 'version']],
]);
