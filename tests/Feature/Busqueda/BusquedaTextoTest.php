<?php

use App\Models\Mascota;
use App\Models\Propietario;
use App\Services\BusquedaTexto;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function nombresEncontrados(string $termino): array
{
    return BusquedaTexto::aplicar(Propietario::query(), ['propietarios.nombre', 'propietarios.apellido'], $termino)
        ->orderBy('nombre')
        ->pluck('nombre')
        ->all();
}

test('normaliza mayúsculas, acentos y espacios', function () {
    expect(BusquedaTexto::normalizar("  Ñandú   PÉREZ\tLópez "))->toBe('nandu perez lopez')
        ->and(BusquedaTexto::palabras('uno dos uno tres cuatro cinco seis siete'))->toBe(['uno', 'dos', 'tres', 'cuatro', 'cinco'])
        ->and(BusquedaTexto::palabras('   '))->toBe([]);
});

test('busca sin distinguir mayúsculas ni acentos en ambos sentidos', function () {
    PropietarioFactory::new()->create(['nombre' => 'José', 'apellido' => 'Núñez']);
    PropietarioFactory::new()->create(['nombre' => 'Maria', 'apellido' => 'Lopez']);

    expect(nombresEncontrados('jose'))->toBe(['José'])
        ->and(nombresEncontrados('NUÑEZ'))->toBe(['José'])
        ->and(nombresEncontrados('maría lópez'))->toBe(['Maria']);
});

test('cada palabra debe coincidir en alguna columna', function () {
    PropietarioFactory::new()->create(['nombre' => 'Ana', 'apellido' => 'Ruiz']);
    PropietarioFactory::new()->create(['nombre' => 'Ana', 'apellido' => 'Soto']);

    expect(nombresEncontrados('ana ruiz'))->toHaveCount(1)
        ->and(nombresEncontrados('ana'))->toHaveCount(2)
        ->and(nombresEncontrados('ana gomez'))->toBe([]);
});

test('los comodines del término se buscan literalmente', function () {
    PropietarioFactory::new()->create(['nombre' => 'Cien%', 'apellido' => 'A']);
    PropietarioFactory::new()->create(['nombre' => 'Cienfuegos', 'apellido' => 'B']);
    PropietarioFactory::new()->create(['nombre' => 'a_b', 'apellido' => 'C']);
    PropietarioFactory::new()->create(['nombre' => 'axb', 'apellido' => 'D']);

    expect(nombresEncontrados('cien%'))->toBe(['Cien%'])
        ->and(nombresEncontrados('a_b'))->toBe(['a_b'])
        ->and(nombresEncontrados('%'))->toBe(['Cien%']);
});

test('un término vacío no filtra', function () {
    PropietarioFactory::new()->count(2)->create();

    expect(nombresEncontrados(''))->toHaveCount(2);
});

test('rechaza columnas que no son identificadores', function () {
    PropietarioFactory::new()->create();

    BusquedaTexto::aplicar(Propietario::query(), ['nombre) OR 1=1 --'], 'x')->get();
})->throws(InvalidArgumentException::class);

test('busca dentro de relaciones con restricción', function () {
    $mascota = MascotaFactory::new()->create(['nombre' => 'Firulais']);
    $activo = PropietarioFactory::new()->create(['nombre' => 'Óscar']);
    $inactivo = PropietarioFactory::new()->create(['nombre' => 'Oscarito']);
    $mascota->propietarios()->attach($activo->id, ['estado' => 'activo']);
    $mascota->propietarios()->attach($inactivo->id, ['estado' => 'inactivo']);

    $columnas = ['mascotas.nombre', 'propietarios' => [
        '__restriccion' => fn ($q) => $q->where('mascota_propietario.estado', 'activo'),
        'propietarios.nombre',
    ]];

    expect(BusquedaTexto::aplicar(Mascota::query(), $columnas, 'oscar')->count())->toBe(1)
        ->and(BusquedaTexto::aplicar(Mascota::query(), $columnas, 'oscarito')->count())->toBe(0);
});

test('resolver una conexión SQLite no la abre: la función se registra en la primera consulta', function () {
    config(['database.connections.sqlite_perezosa' => [
        'driver' => 'sqlite',
        'database' => storage_path('framework/testing/no-existe-'.uniqid().'.sqlite'),
        'prefix' => '',
    ]]);

    $conexion = DB::connection('sqlite_perezosa');

    expect($conexion->getRawPdo())->toBeInstanceOf(Closure::class)
        ->and(DB::selectOne("select pf_normalizar('Ñandú PÉREZ') as texto")->texto)->toBe('nandu perez');

    DB::purge('sqlite_perezosa');
});
