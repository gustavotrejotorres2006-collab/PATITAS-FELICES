<?php

/**
 * Raza dependiente de la especie en los formularios de mascota: una raza del
 * catálogo de otra especie se rechaza; un texto que no es raza del catálogo se
 * acepta como «Otra raza».
 */

use App\Http\Requests\Portal\MascotaRequest;
use App\Models\Especie;
use App\Models\Mascota;
use App\Models\Raza;
use App\Rules\RazaDeEspecie;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
    $this->perro = Especie::query()->create(['clave' => 'perro', 'nombre' => 'Perro', 'orden' => 1, 'activo' => true]);
    $this->gato = Especie::query()->create(['clave' => 'gato', 'nombre' => 'Gato', 'orden' => 2, 'activo' => true]);
    Raza::query()->create(['especie_id' => $this->perro->id, 'nombre' => 'Pastor Alemán', 'tipo' => Raza::TIPO_RAZA, 'orden' => 1, 'activo' => true]);
    Raza::query()->create(['especie_id' => $this->perro->id, 'nombre' => 'Otra raza', 'tipo' => Raza::TIPO_OTRA, 'orden' => 99, 'activo' => true]);
    Raza::query()->create(['especie_id' => $this->gato->id, 'nombre' => 'Siamés', 'tipo' => Raza::TIPO_RAZA, 'orden' => 1, 'activo' => true]);
    Raza::query()->create(['especie_id' => $this->gato->id, 'nombre' => 'Persa', 'tipo' => Raza::TIPO_RAZA, 'orden' => 2, 'activo' => false]);
});

function validaRaza(string $especie, ?string $raza, string $prefijo = ''): bool
{
    $datos = $prefijo === ''
        ? ['especie' => $especie, 'raza' => $raza]
        : [rtrim($prefijo, '.') => ['especie' => $especie, 'raza' => $raza]];

    return Validator::make($datos, ["{$prefijo}raza" => [new RazaDeEspecie("{$prefijo}especie")]])->passes();
}

it('acepta la raza de la especie, texto libre y vacío; rechaza la de otra especie', function (string $especie, ?string $raza, bool $valida): void {
    expect(validaRaza($especie, $raza))->toBe($valida)
        ->and(validaRaza($especie, $raza, 'mascota_nueva.'))->toBe($valida);
})->with([
    'raza del catálogo de la especie' => ['perro', 'Pastor Alemán', true],
    'sin acentos ni mayúsculas' => ['perro', 'pastor aleman', true],
    'texto libre (otra raza)' => ['perro', 'Xoloitzcuintle mini', true],
    'vacía' => ['perro', null, true],
    'raza de otra especie' => ['perro', 'Siamés', false],
    'raza de otra especie sin acentos' => ['gato', 'pastor aleman', false],
]);

it('el alta de mascota del personal aplica la regla y guarda raza_id o texto libre', function (): void {
    $admin = UserFactory::new()->administrador()->create();
    $propietario = PropietarioFactory::new()->create();
    $ruta = route('portal.propietarios.mascotas.store', $propietario);

    $this->actingAs($admin)
        ->post($ruta, ['nombre' => 'Mal', 'especie' => 'perro', 'raza' => 'Siamés'])
        ->assertSessionHasErrors(['raza' => RazaDeEspecie::MENSAJE]);

    $this->post($ruta, ['nombre' => 'Rex', 'especie' => 'perro', 'raza' => 'pastor alemán'])->assertSessionHasNoErrors();
    $this->post($ruta, ['nombre' => 'Toby', 'especie' => 'perro', 'raza' => 'Criollo de rancho'])->assertSessionHasNoErrors();

    expect(Mascota::query()->where('nombre', 'Rex')->value('raza_id'))->not->toBeNull()
        ->and(Mascota::query()->where('nombre', 'Toby')->first()->only(['raza', 'raza_id']))->toBe(['raza' => 'Criollo de rancho', 'raza_id' => null])
        ->and(Mascota::query()->where('nombre', 'Mal')->exists())->toBeFalse();
});

it('los formularios reciben el catálogo de especies con sus razas activas', function (): void {
    $admin = UserFactory::new()->administrador()->create();
    $propietario = PropietarioFactory::new()->create();
    $mascota = MascotaFactory::new()->create();

    $this->actingAs($admin);

    foreach ([
        route('portal.propietarios.mascotas.create', $propietario),
        route('portal.mascotas.edit', $mascota),
    ] as $ruta) {
        $catalogo = $this->get($ruta)->assertOk()->viewData('especiesCatalogo')->keyBy('clave');

        expect($catalogo->keys()->all())->toBe(['perro', 'gato'])
            ->and($catalogo['gato']->razas->pluck('nombre')->all())->toBe(['Siamés'])
            ->and($catalogo['perro']->razas->firstWhere('tipo', Raza::TIPO_OTRA)?->nombre)->toBe('Otra raza');
    }
});

it('la lista de mascotas ofrece las razas de la especie filtrada', function (): void {
    $admin = UserFactory::new()->administrador()->create();

    $this->actingAs($admin);

    expect($this->get(route('portal.mascotas.index', ['especie' => 'gato']))->viewData('razas'))->toBe(['Siamés' => 'Siamés'])
        ->and($this->get(route('portal.mascotas.index'))->viewData('razas'))->toBe([])
        ->and($this->get(route('portal.mascotas.index'))->viewData('especies'))->toBe(['perro' => 'Perro', 'gato' => 'Gato']);
});

it('las reglas reutilizables incluyen la regla de raza con el prefijo', function (): void {
    expect(collect(MascotaRequest::reglas('mascota_nueva.')['mascota_nueva.raza'])->contains(fn ($regla) => $regla instanceof RazaDeEspecie))->toBeTrue();
});
