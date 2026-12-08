<?php

/**
 * Orden de bloqueo de productos en los flujos que consumen varios a la vez.
 *
 * `HospitalizacionService::completeSurgery()` (insumos) y
 * `ClinicaService::recordAppointment()` (vacunas) bloquean todos los productos
 * implicados en una sola consulta ordenada por `id` ascendente
 * (`InventarioService::bloquearProductos()`) antes de tocar ningún lote, sin
 * importar el orden en que llegan. Así dos flujos simultáneos adquieren los
 * productos en el mismo orden y no se interbloquean.
 *
 * SQLite no emite `FOR UPDATE`, por lo que se verifica la consulta de bloqueo
 * por su forma (`id in (...)` con `order by "id"`; los ids enteros van en el
 * SQL, no como bindings), sus ids en orden ascendente y su posición: antes de
 * cualquier lectura de lotes.
 */

use App\Models\CatalogoVacuna;
use App\Services\ClinicaService;
use App\Services\HospitalizacionService;
use App\Services\InventarioService;
use Carbon\CarbonImmutable;
use Database\Factories\CirugiaFactory;
use Database\Factories\CitaFactory;
use Database\Factories\ProductoFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 10:30:00'));
});

/**
 * Ejecuta el callback y devuelve su SQL en orden.
 *
 * @return list<array{sql: string}>
 */
function bloqueoOrdenConsultas(Closure $callback): array
{
    $consultas = [];
    DB::listen(function (QueryExecuted $consulta) use (&$consultas): void {
        $consultas[] = ['sql' => $consulta->sql];
    });

    $callback();

    return $consultas;
}

/**
 * Comprueba que la consulta de bloqueo de productos lleva los ids indicados
 * en orden ascendente y precede a toda lectura de lotes.
 *
 * @param  list<array{sql: string}>  $consultas
 * @param  list<int>  $ids
 */
function bloqueoOrdenVerificar(array $consultas, array $ids): void
{
    $posicionBloqueo = collect($consultas)->search(fn (array $consulta): bool => str_contains($consulta['sql'], 'from "productos" where "productos"."id" in')
        && str_contains($consulta['sql'], 'order by "id" asc'));
    $primerLote = collect($consultas)->search(fn (array $consulta): bool => str_contains($consulta['sql'], 'from "lotes_inventario"'));

    sort($ids);
    preg_match('/"id" in \(([\d, ]+)\)/', (string) ($consultas[$posicionBloqueo]['sql'] ?? ''), $coincidencia);

    expect($posicionBloqueo)->toBeInt()
        ->and(array_map('intval', explode(',', $coincidencia[1] ?? '')))->toBe($ids)
        ->and($primerLote)->toBeInt()
        ->and($posicionBloqueo)->toBeLessThan($primerLote);
}

it('bloquea los insumos de la cirugía en orden de id antes de consumir lotes', function (): void {
    $cirugia = CirugiaFactory::new()->create(['programada_at' => now()->subHour()]);
    $primero = ProductoFactory::new()->conStock(5)->create();
    $segundo = ProductoFactory::new()->conStock(5)->create();
    $usuario = $cirugia->atencion->profesional->user;

    $consultas = bloqueoOrdenConsultas(fn () => app(HospitalizacionService::class)->completeSurgery($cirugia, [
        ['producto_id' => $segundo->id, 'cantidad' => 1],
        ['producto_id' => $primero->id, 'cantidad' => 2],
    ], $usuario));

    bloqueoOrdenVerificar($consultas, [$primero->id, $segundo->id]);
    expect($cirugia->fresh()->estado)->toBe('completada')
        ->and((float) $primero->lotes()->sole()->cantidad_disponible)->toBe(3.0)
        ->and((float) $segundo->lotes()->sole()->cantidad_disponible)->toBe(4.0);
});

it('bloquea los productos de las vacunas en orden de id antes de consumir lotes', function (): void {
    $cita = CitaFactory::new()->enCurso()->create();
    $primero = ProductoFactory::new()->vacuna()->conStock(5)->create();
    $segundo = ProductoFactory::new()->vacuna()->conStock(5)->create();
    $vacunas = CatalogoVacuna::query()
        ->with('producto')
        ->whereIn('producto_id', [$primero->id, $segundo->id])
        ->orderByDesc('producto_id')
        ->get();

    $consultas = bloqueoOrdenConsultas(fn () => app(ClinicaService::class)->recordAppointment(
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
    ));

    bloqueoOrdenVerificar($consultas, [$primero->id, $segundo->id]);
    expect((float) $primero->lotes()->sole()->cantidad_disponible)->toBe(4.0)
        ->and((float) $segundo->lotes()->sole()->cantidad_disponible)->toBe(4.0);
});
