<?php

/**
 * Protección del expediente clínico (P-09).
 *
 * Una atención con historial no puede eliminarse ni con Eloquent (evento `deleting`
 * del modelo `Atencion`) ni por SQL directo (llaves foráneas `restrictOnDelete`), y
 * lo mismo aplica a cirugías con insumos y hospitalizaciones con monitoreos. Una
 * mascota con atenciones tampoco admite el borrado físico.
 */

use App\Models\Alergia;
use App\Models\AntecedenteClinico;
use App\Models\Atencion;
use App\Models\AtencionDiagnostico;
use App\Models\CatalogoVacuna;
use App\Models\CirugiaInsumo;
use App\Models\Desparasitacion;
use App\Models\Hospitalizacion;
use App\Models\MonitoreoHospitalario;
use App\Models\NotaClinica;
use App\Models\Seguimiento;
use App\Models\SignosVitales;
use App\Models\Vacunacion;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Registra en la atención un elemento de historial del tipo indicado y lo devuelve.
 */
function proteccionRegistrarHistorial(string $tipo, Atencion $atencion): Model
{
    return match ($tipo) {
        'signos vitales' => SignosVitales::query()->create(['atencion_id' => $atencion->id, 'peso_kg' => 9.8]),
        'nota clínica' => NotaClinica::query()->create([
            'atencion_id' => $atencion->id,
            'profesional_id' => $atencion->profesional_id,
            'autor_id' => $atencion->creado_por,
            'contenido' => 'Exploración física sin hallazgos.',
            'version' => 1,
        ]),
        'diagnóstico' => AtencionDiagnostico::query()->create([
            'atencion_id' => $atencion->id,
            'diagnostico_personalizado' => 'Otitis externa.',
        ]),
        'cirugía' => CirugiaFactory::new()->create(['atencion_id' => $atencion->id]),
        'hospitalización' => proteccionHospitalizar($atencion),
        'vacunación' => Vacunacion::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'vacuna_id' => CatalogoVacuna::query()->create(['nombre' => 'Rabia'])->id,
            'atencion_id' => $atencion->id,
            'fecha_aplicacion' => '2026-11-20',
        ]),
        'desparasitación' => Desparasitacion::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'atencion_id' => $atencion->id,
            'producto' => 'Praziquantel',
            'fecha' => '2026-11-20',
        ]),
        'antecedente clínico' => AntecedenteClinico::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'atencion_id' => $atencion->id,
            'tipo' => 'quirurgico',
            'descripcion' => 'Esterilización previa.',
        ]),
        'seguimiento' => Seguimiento::query()->create([
            'mascota_id' => $atencion->mascota_id,
            'atencion_id' => $atencion->id,
            'fecha_programada' => '2026-12-04 10:00:00',
            'motivo' => 'Revisión de herida.',
        ]),
        'alergia' => tap(new Alergia(['mascota_id' => $atencion->mascota_id, 'sustancia' => 'Penicilina']), function (Alergia $alergia) use ($atencion): void {
            $alergia->atencion_id = $atencion->id;
            $alergia->save();
        }),
    };
}

/**
 * Ingresa la mascota de la atención en un espacio clínico.
 */
function proteccionHospitalizar(Atencion $atencion): Hospitalizacion
{
    return Hospitalizacion::query()->create([
        'folio' => 'HOS-PROTECCION-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->create()->id,
        'ingresada_at' => now(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);
}

it('impide eliminar con Eloquent una atención con historial clínico', function (string $tipo): void {
    $atencion = AtencionFactory::new()->create();
    $registro = proteccionRegistrarHistorial($tipo, $atencion);

    expect(fn () => $atencion->delete())->toThrow(LogicException::class, 'tiene historial clínico');

    $this->assertModelExists($atencion);
    expect($registro->fresh()->atencion_id)->toBe($atencion->id);
})->with([
    'signos vitales', 'nota clínica', 'diagnóstico', 'cirugía', 'hospitalización',
    'vacunación', 'desparasitación', 'antecedente clínico', 'seguimiento', 'alergia',
]);

it('rechaza por integridad referencial el borrado directo de una atención con historial', function (string $tipo): void {
    $atencion = AtencionFactory::new()->create();
    $registro = proteccionRegistrarHistorial($tipo, $atencion);

    expect(fn () => DB::table('atenciones')->where('id', $atencion->id)->delete())
        ->toThrow(QueryException::class);

    $this->assertModelExists($atencion);
    $this->assertModelExists($registro);
})->with(['signos vitales', 'nota clínica', 'diagnóstico', 'cirugía', 'hospitalización', 'alergia']);

it('rechaza por integridad referencial el borrado directo de una cirugía con insumos', function (): void {
    $cirugia = CirugiaFactory::new()->create();
    $insumo = CirugiaInsumo::query()->create([
        'cirugia_id' => $cirugia->id,
        'producto_id' => ProductoFactory::new()->create()->id,
        'cantidad' => 2,
        'costo_unitario' => 15,
    ]);

    expect(fn () => DB::table('cirugias')->where('id', $cirugia->id)->delete())
        ->toThrow(QueryException::class);

    $this->assertModelExists($cirugia);
    $this->assertModelExists($insumo);
});

it('rechaza por integridad referencial el borrado directo de una hospitalización con monitoreos', function (): void {
    $atencion = AtencionFactory::new()->create();
    $hospitalizacion = proteccionHospitalizar($atencion);
    $monitoreo = MonitoreoHospitalario::query()->create([
        'hospitalizacion_id' => $hospitalizacion->id,
        'registrada_por' => $atencion->creado_por,
        'registrada_at' => now(),
        'tratamiento' => 'Fluidoterapia.',
        'nota_progreso' => 'Paciente estable.',
    ]);

    expect(fn () => DB::table('hospitalizaciones')->where('id', $hospitalizacion->id)->delete())
        ->toThrow(QueryException::class);

    $this->assertModelExists($hospitalizacion);
    $this->assertModelExists($monitoreo);
});

it('rechaza el borrado físico de una mascota con atenciones y conserva su expediente', function (): void {
    $mascota = MascotaFactory::new()->create();
    $atencion = AtencionFactory::new()->sinCita()->conNotaClinica()->create(['mascota_id' => $mascota->id]);

    expect(fn () => $mascota->forceDelete())->toThrow(QueryException::class);
    expect(fn () => DB::table('mascotas')->where('id', $mascota->id)->delete())->toThrow(QueryException::class);

    $this->assertModelExists($mascota);
    $this->assertModelExists($atencion);
    expect($atencion->notas()->count())->toBe(1);
});

it('permite eliminar una atención sin historial clínico', function (): void {
    $atencion = AtencionFactory::new()->create();

    $atencion->delete();

    $this->assertModelMissing($atencion);
});

it('resuelve con carga anticipada todas las relaciones del historial clínico', function (): void {
    $atencion = AtencionFactory::new()->conNotaClinica()->conDiagnostico()->conSignosVitales()->create();
    $registros = collect(['cirugía', 'hospitalización', 'vacunación', 'desparasitación', 'antecedente clínico', 'seguimiento', 'alergia'])
        ->mapWithKeys(fn (string $tipo): array => [$tipo => proteccionRegistrarHistorial($tipo, $atencion)]);

    $cargada = Atencion::query()->with(Atencion::RELACIONES_HISTORIAL)->findOrFail($atencion->id);

    expect($cargada->signosVitales)->toHaveCount(1)
        ->and($cargada->notas)->toHaveCount(1)
        ->and($cargada->diagnosticos)->toHaveCount(1)
        ->and($cargada->cirugias->modelKeys())->toBe([$registros['cirugía']->id])
        ->and($cargada->hospitalizaciones->modelKeys())->toBe([$registros['hospitalización']->id])
        ->and($cargada->vacunaciones->modelKeys())->toBe([$registros['vacunación']->id])
        ->and($cargada->desparasitaciones->modelKeys())->toBe([$registros['desparasitación']->id])
        ->and($cargada->antecedentesClinicos->modelKeys())->toBe([$registros['antecedente clínico']->id])
        ->and($cargada->seguimientos->modelKeys())->toBe([$registros['seguimiento']->id])
        ->and($cargada->alergias->modelKeys())->toBe([$registros['alergia']->id]);
});

it('cambia a restrict las llaves del expediente y su rollback restaura la cascada', function (): void {
    config(['database.connections.expediente_aislado' => [
        'driver' => 'sqlite',
        'database' => ':memory:',
        'prefix' => '',
        'foreign_key_constraints' => true,
    ]]);
    $llaves = [
        'signos_vitales' => 'atencion_id',
        'notas_clinicas' => 'atencion_id',
        'atencion_diagnosticos' => 'atencion_id',
        'cirugias' => 'atencion_id',
        'hospitalizaciones' => 'atencion_id',
        'cirugia_insumos' => 'cirugia_id',
        'monitoreos_hospitalarios' => 'hospitalizacion_id',
    ];
    $politicas = fn (): array => collect($llaves)
        ->map(fn (string $columna, string $tabla): ?string => collect(Schema::connection('expediente_aislado')->getForeignKeys($tabla))
            ->firstWhere('columns', [$columna])['on_delete'] ?? null)
        ->all();
    $migracion = require database_path('migrations/2026_11_27_105112_restrict_delete_on_clinical_record_foreign_keys.php');
    Artisan::call('migrate', ['--database' => 'expediente_aislado', '--no-interaction' => true]);
    $despuesDeMigrar = $politicas();
    $conexionOriginal = DB::getDefaultConnection();

    try {
        DB::setDefaultConnection('expediente_aislado');
        $migracion->down();
    } finally {
        DB::setDefaultConnection($conexionOriginal);
    }

    $despuesDeRevertir = $politicas();
    DB::purge('expediente_aislado');

    expect($despuesDeMigrar)->toBe(array_fill_keys(array_keys($llaves), 'restrict'))
        ->and($despuesDeRevertir)->toBe(array_fill_keys(array_keys($llaves), 'cascade'));
});
