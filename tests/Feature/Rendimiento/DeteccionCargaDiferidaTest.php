<?php

/**
 * Detección de cargas diferidas (N+1) configurada en
 * `AppServiceProvider::configureLazyLoadingDetection()`.
 *
 * Laravel solo marca para prevención los modelos hidratados en un resultado de
 * más de un registro, por eso cada escenario carga al menos dos citas o vacunas.
 */

use App\Models\Atencion;
use App\Models\CatalogoVacuna;
use App\Models\Cita;
use App\Services\ClinicaService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Illuminate\Database\LazyLoadingViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));
});

it('lanza una excepción al cargar de forma diferida una relación en una colección', function (): void {
    CitaFactory::new()->count(2)->create();

    $citas = Cita::query()->orderBy('id')->get();

    expect(fn () => $citas->first()->mascota)
        ->toThrow(LazyLoadingViolationException::class, 'Attempted to lazy load [mascota] on model ['.Cita::class.']');
});

it('permite la carga diferida en modelos recién creados o sin persistir', function (string $estado): void {
    $creadas = CitaFactory::new()->count(2)->create();
    $cita = Cita::query()->orderBy('id')->get()->first();

    if ($estado === 'recién creado') {
        $cita->wasRecentlyCreated = true;
    } else {
        $cita->exists = false;
    }

    expect($cita->mascota->id)->toBe($creadas->first()->mascota_id);
})->with(['recién creado', 'sin persistir']);

it('no lanza excepción cuando la relación se carga con eager loading', function (): void {
    $creadas = CitaFactory::new()->count(2)->create();

    $mascotas = Cita::query()->with('mascota')->orderBy('id')->get()
        ->map(fn (Cita $cita): int => $cita->mascota->id)
        ->all();

    expect($mascotas)->toBe($creadas->pluck('mascota_id')->all());
});

it('registra la atención con varias vacunas cargadas sin su producto', function (): void {
    $cita = CitaFactory::new()->enCurso()->create();
    $primerProducto = ProductoFactory::new()->vacuna()->conStock(5)->create();
    $segundoProducto = ProductoFactory::new()->vacuna()->conStock(5)->create();
    $vacunas = CatalogoVacuna::query()
        ->whereIn('producto_id', [$primerProducto->id, $segundoProducto->id])
        ->orderBy('id')
        ->get();

    $atencion = app(ClinicaService::class)->recordAppointment(
        $cita,
        $cita->profesional,
        $cita->profesional->user,
        [
            'fecha_atencion' => '2026-12-02T10:15',
            'diagnostico' => 'Sano',
            'nota' => 'Aplicación de vacunas.',
            'vacunas_aplicadas' => $vacunas->pluck('id')->all(),
        ],
        $vacunas,
        app(InventarioService::class),
    );

    expect($vacunas)->toHaveCount(2)
        ->and($atencion)->toBeInstanceOf(Atencion::class)
        ->and((float) $primerProducto->lotes()->first()->cantidad_disponible)->toBe(4.0)
        ->and((float) $segundoProducto->lotes()->first()->cantidad_disponible)->toBe(4.0);

    foreach ([$primerProducto, $segundoProducto] as $indice => $producto) {
        $this->assertDatabaseHas('vacunaciones', [
            'atencion_id' => $atencion->id,
            'mascota_id' => $cita->mascota_id,
            'vacuna_id' => $vacunas[$indice]->id,
            'lote' => $producto->lotes()->first()->numero_lote,
        ]);
    }
    $this->assertDatabaseCount('vacunaciones', 2);
});

it('fuera de las pruebas registra un aviso y carga la relación', function (): void {
    $creadas = CitaFactory::new()->count(2)->create();
    $this->app['env'] = 'local';
    Log::spy();

    $mascota = Cita::query()->orderBy('id')->get()->first()->mascota;

    expect($mascota->id)->toBe($creadas->first()->mascota_id);
    Log::shouldHaveReceived('warning')
        ->once()
        ->with('Carga diferida de relación detectada.', [
            'modelo' => Cita::class,
            'relacion' => 'mascota',
        ]);
});
