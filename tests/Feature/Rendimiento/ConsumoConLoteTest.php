<?php

/**
 * Regresión de U1 y U2:
 *
 * - U1: `InventarioService::consume()` devuelve cada movimiento con la relación
 *   `lote` ya cargada, de modo que leer `numero_lote` no dispara una consulta.
 * - U2: `AtencionController::store` carga las vacunas con su `producto`.
 *
 * Los casos de un solo lote ya están cubiertos en
 * `AtencionManagementTest::test_veterinarian_can_record_an_appointment_and_only_applied_vaccines_enter_the_history`,
 * `HospitalizacionManagementTest::test_surgery_consumes_supplies_atomically_and_marks_the_operating_room_for_disinfection`
 * y `Integridad/AtomicidadTest`; aquí se cubre el reparto FEFO entre dos lotes.
 *
 * `Model::preventLazyLoading()` solo marca los modelos hidratados en un resultado de
 * más de un registro: protege U2 (se aplican dos vacunas) pero no los movimientos
 * creados con `create()`, por eso U1 se comprueba con `relationLoaded()` y el
 * registro de consultas.
 */

use App\Models\CatalogoVacuna;
use App\Models\Cirugia;
use App\Models\LoteInventario;
use App\Models\MovimientoInventario;
use App\Models\Producto;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
});

afterEach(function (): void {
    Model::preventLazyLoading(false);
});

/**
 * Producto con dos lotes vigentes: el que caduca antes (10 unidades) y el
 * siguiente (10 unidades), creados en orden inverso para que FEFO decida.
 *
 * @return array{producto: Producto, posterior: LoteInventario, proximo: LoteInventario}
 */
function consumoLoteProductoConDosLotes(?ProductoFactory $factory = null): array
{
    $producto = ($factory ?? ProductoFactory::new())->create();

    return [
        'producto' => $producto,
        'posterior' => LoteInventarioFactory::new()->caducaEn(40)->create(['producto_id' => $producto->id, 'numero_lote' => 'LOTE-POSTERIOR']),
        'proximo' => LoteInventarioFactory::new()->caducaEn(5)->create(['producto_id' => $producto->id, 'numero_lote' => 'LOTE-PROXIMO']),
    ];
}

it('devuelve cada movimiento con su lote cargado sin consultas adicionales', function (): void {
    ['producto' => $producto, 'posterior' => $posterior, 'proximo' => $proximo] = consumoLoteProductoConDosLotes();

    $movimientos = app(InventarioService::class)->consume($producto, 12, null, 'Consumo repartido');

    DB::flushQueryLog();
    DB::enableQueryLog();
    $lotes = $movimientos->map(fn (MovimientoInventario $movimiento): array => [
        'cargado' => $movimiento->relationLoaded('lote'),
        'lote_id' => $movimiento->lote->id,
        'numero_lote' => $movimiento->lote->numero_lote,
        'estado' => $movimiento->lote->estado,
    ])->all();

    expect(DB::getQueryLog())->toBeEmpty()
        ->and($lotes)->toBe([
            ['cargado' => true, 'lote_id' => $proximo->id, 'numero_lote' => 'LOTE-PROXIMO', 'estado' => 'agotado'],
            ['cargado' => true, 'lote_id' => $posterior->id, 'numero_lote' => 'LOTE-POSTERIOR', 'estado' => 'disponible'],
        ]);
});

it('guarda en la vacunación el número del lote que caduca primero', function (): void {
    ['producto' => $producto, 'proximo' => $proximo, 'posterior' => $posterior] = consumoLoteProductoConDosLotes(ProductoFactory::new()->vacuna());
    $segundaVacuna = consumoLoteProductoConDosLotes(ProductoFactory::new()->vacuna());
    $vacunas = CatalogoVacuna::query()
        ->whereIn('producto_id', [$producto->id, $segundaVacuna['producto']->id])
        ->orderBy('id')
        ->pluck('id')
        ->all();
    $profesional = ProfesionalFactory::new()->veterinario()->create();
    $cita = CitaFactory::new()->enCurso()->confirmada()->create(['profesional_id' => $profesional->id]);

    Model::preventLazyLoading();

    $this->actingAs($profesional->user)
        ->post(route('portal.atenciones.store', $cita), [
            'fecha_atencion' => now()->format('Y-m-d\TH:i'),
            'diagnostico' => 'Paciente sano.',
            'nota' => 'Se aplican las vacunas del esquema.',
            'vacunas_aplicadas' => $vacunas,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('vacunaciones', ['vacuna_id' => $vacunas[0], 'lote' => 'LOTE-PROXIMO']);
    $this->assertDatabaseHas('vacunaciones', ['vacuna_id' => $vacunas[1], 'lote' => 'LOTE-PROXIMO']);
    expect((float) $proximo->fresh()->cantidad_disponible)->toBe(9.0)
        ->and((float) $posterior->fresh()->cantidad_disponible)->toBe(10.0);
});

it('registra en los insumos de la cirugía el número de cada lote consumido', function (): void {
    ['producto' => $producto, 'proximo' => $proximo, 'posterior' => $posterior] = consumoLoteProductoConDosLotes();
    $atencion = AtencionFactory::new()->conNotaClinica()->create();
    $cirugia = Cirugia::query()->create([
        'folio' => 'CIR-CONSUMO-LOTE',
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => now()->subHour(),
        'duracion_minutos' => 60,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now()->subDay(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);

    Model::preventLazyLoading();

    $this->actingAs($atencion->profesional->user)
        ->post(route('portal.cirugias.completar', $cirugia), [
            'insumos' => [['producto_id' => $producto->id, 'cantidad' => 12]],
        ])
        ->assertRedirect(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertSessionHasNoErrors();

    $insumos = DB::table('cirugia_insumos')
        ->where('cirugia_id', $cirugia->id)
        ->orderBy('id')
        ->get(['lote_id', 'numero_lote', 'cantidad'])
        ->map(fn (object $insumo): array => [$insumo->lote_id, $insumo->numero_lote, (float) $insumo->cantidad])
        ->all();

    expect($insumos)->toBe([
        [$proximo->id, 'LOTE-PROXIMO', 10.0],
        [$posterior->id, 'LOTE-POSTERIOR', 2.0],
    ]);
});
