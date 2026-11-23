<?php

/**
 * Regresión: `ClinicaService::recordAppointment` debe recargar el producto de cada
 * vacuna dentro de la transacción. Si el producto se desactiva después de que el
 * controlador cargó la colección, la atención se rechaza con un error de validación
 * y no con el 404 que lanzaba `InventarioService::consume`.
 */

use App\Models\Atencion;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Models\Producto;
use App\Services\ClinicaService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));

    $this->cita = CitaFactory::new()->enCurso()->create();
    $this->producto = ProductoFactory::new()->vacuna()->conStock(5)->create();
    $this->vacunas = CatalogoVacuna::query()
        ->with('producto')
        ->where('producto_id', $this->producto->id)
        ->get();
});

/**
 * Registra la atención de la cita del escenario con la colección de vacunas indicada.
 */
function registrarAtencionConVacunas(Cita $cita, Collection $vacunas): Atencion
{
    return app(ClinicaService::class)->recordAppointment(
        $cita,
        $cita->profesional,
        $cita->profesional->user,
        [
            'fecha_atencion' => '2026-12-02T10:15',
            'diagnostico' => 'Sano',
            'nota' => 'Aplicación de vacuna.',
            'vacunas_aplicadas' => $vacunas->pluck('id')->all(),
        ],
        $vacunas,
        app(InventarioService::class),
    );
}

it('rechaza con validación la vacuna cuyo producto se desactivó tras cargar la colección', function (): void {
    $vacuna = $this->vacunas->first();
    $movimientosPrevios = $this->producto->lotes()->first()->movimientos()->count();

    Producto::query()->whereKey($this->producto->id)->update(['estado' => 'inactivo']);

    expect($vacuna->producto->estado)->toBe('activo');

    try {
        registrarAtencionConVacunas($this->cita, $this->vacunas);
        $this->fail('Se esperaba una ValidationException.');
    } catch (ValidationException $exception) {
        expect($exception->errors())->toBe([
            'vacunas_aplicadas' => ["La vacuna {$vacuna->nombre} no tiene un producto activo vinculado al inventario."],
        ]);
    }

    $lote = $this->producto->lotes()->first();

    $this->assertDatabaseCount('atenciones', 0);
    $this->assertDatabaseCount('vacunaciones', 0);
    expect($lote->movimientos()->count())->toBe($movimientosPrevios)
        ->and((float) $lote->cantidad_disponible)->toBe(5.0)
        ->and($this->cita->fresh()->estado)->toBe($this->cita->estado);
});

it('registra la vacunación cuando el producto sigue activo', function (): void {
    $atencion = registrarAtencionConVacunas($this->cita, $this->vacunas);

    $lote = $this->producto->lotes()->first();

    $this->assertDatabaseHas('vacunaciones', [
        'atencion_id' => $atencion->id,
        'mascota_id' => $this->cita->mascota_id,
        'vacuna_id' => $this->vacunas->first()->id,
        'lote' => $lote->numero_lote,
    ]);
    expect((float) $lote->cantidad_disponible)->toBe(4.0)
        ->and($this->cita->fresh()->estado)->toBe('completada');
});
