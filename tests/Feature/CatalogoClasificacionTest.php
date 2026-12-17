<?php

use App\Models\CategoriaProducto;
use App\Models\CategoriaServicio;
use App\Models\Especialidad;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Mascota;
use App\Models\Producto;
use App\Models\Raza;
use App\Services\CatalogoInicialService;
use Database\Factories\MascotaFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Usa el catálogo real del repositorio (incluido `clasificacion.php`) con el
 * disco público simulado.
 */
beforeEach(function (): void {
    Storage::fake('public');

    $this->catalogo = require database_path('data/catalogo-inicial/catalogo.php');
    $this->clasificacion = require database_path('data/catalogo-inicial/clasificacion.php');

    app()->when(CatalogoInicialService::class)
        ->needs('$directorioCatalogo')
        ->give(database_path('data/catalogo-inicial'));
});

it('carga especies con sus razas, especialidades, marcas y la jerarquía de categorías', function (): void {
    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain(sprintf('Clasificación: %d especies,', count($this->clasificacion['especies'])))
        ->assertSuccessful();

    expect(Especie::query()->pluck('clave')->sort()->values()->all())->toBe(collect(Mascota::ESPECIES)->sort()->values()->all());

    $perro = Especie::query()->where('clave', 'perro')->sole();
    expect($perro->razas()->where('tipo', Raza::TIPO_MESTIZO)->pluck('nombre')->all())->toBe(['Mestizo']);
    expect($perro->razas()->where('tipo', Raza::TIPO_OTRA)->pluck('nombre')->all())->toBe(['Otra raza']);
    expect($perro->razas()->where('nombre', 'Xoloitzcuintle')->exists())->toBeTrue();
    expect(Especie::query()->where('clave', 'otro')->sole()->razas()->pluck('tipo')->all())->toBe([Raza::TIPO_OTRA]);

    expect(Especialidad::query()->count())->toBe(count($this->clasificacion['especialidades']));
    expect(Marca::query()->count())->toBe(count($this->clasificacion['marcas']));

    $vacunacion = CategoriaServicio::query()->where('nombre', 'Vacunación')->sole();
    expect($vacunacion->padre?->nombre)->toBe('Medicina preventiva');
    expect(CategoriaServicio::query()->raices()->doesntHave('servicios')->count())->toBe(count($this->clasificacion['grupos_servicio']));

    $todasLasSubcategorias = collect($this->clasificacion['grupos_productos'])->flatten();
    expect(CategoriaProducto::query()->whereIn('nombre', $todasLasSubcategorias)->whereNull('parent_id')->count())->toBe(0);
    expect(CategoriaProducto::query()->whereNull('slug')->count())->toBe(0);
});

it('clasifica los productos del catálogo con marca, contenido, etapa, tamaño y especies', function (): void {
    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    $productos = Producto::query()->with(['marca', 'especies', 'categoria.padre'])->get();

    expect($productos)->toHaveCount(count($this->catalogo['productos']));

    foreach ($productos as $producto) {
        expect($producto->marca)->not->toBeNull()
            ->and($producto->contenido)->not->toBeEmpty()
            ->and($producto->etapa_vida)->toBeIn(Producto::ETAPAS_VIDA)
            ->and($producto->tamano_mascota)->toBeIn(Producto::TAMANOS_MASCOTA)
            ->and($producto->especies)->not->toBeEmpty()
            ->and($producto->categoria->padre)->not->toBeNull();
    }

    $placa = $productos->firstWhere('codigo', 'TDA-ROP-002');
    expect($placa->categoria->nombre)->toBe('Placas e identificación');
    expect($placa->especies->pluck('clave')->sort()->values()->all())->toBe(['gato', 'perro']);
});

it('no duplica nada ni pisa las ediciones de la clínica en una segunda carga', function (): void {
    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    $marcaPropia = Marca::query()->create(['nombre' => 'Marca de la clínica']);
    $croqueta = Producto::query()->where('codigo', 'TDA-ALP-001')->sole();
    $croqueta->update(['marca_id' => $marcaPropia->id, 'contenido' => '5 kg']);
    $croqueta->especies()->sync([Especie::query()->where('clave', 'gato')->value('id')]);
    CategoriaProducto::query()->where('nombre', 'Juguetes')->update(['parent_id' => null]);

    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain('Clasificación: 0 especies, 0 razas, 0 mascotas vinculadas, 0 especialidades, 0 marcas, 1 categorías agrupadas y 0 productos clasificados.')
        ->assertSuccessful();

    $croqueta->refresh()->load('especies');
    expect($croqueta->marca_id)->toBe($marcaPropia->id)
        ->and($croqueta->contenido)->toBe('5 kg')
        ->and($croqueta->especies->pluck('clave')->all())->toBe(['gato']);

    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain('El catálogo inicial ya estaba completo; no se creó nada.')
        ->assertSuccessful();
});

it('respeta el producto que la clínica movió de categoría antes de recategorizar', function (): void {
    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();
    $propia = CategoriaProducto::query()->create(['nombre' => 'Accesorios de paseo']);
    $placa = Producto::query()->where('codigo', 'TDA-ROP-002')->sole();
    $placa->update(['categoria_id' => $propia->id]);

    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    expect($placa->refresh()->categoria_id)->toBe($propia->id);
});

it('vincula las mascotas existentes por su texto sin tocar su fecha de actualización', function (): void {
    $labrador = MascotaFactory::new()->create(['especie' => 'perro', 'raza' => 'labrador retriever']);
    $textoLibre = MascotaFactory::new()->create(['especie' => 'perro', 'raza' => 'Criollo de rancho']);
    $actualizadoAntes = DB::table('mascotas')->where('id', $labrador->id)->value('updated_at');

    expect($labrador->refresh()->especie_id)->toBeNull();

    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    $labrador->refresh();
    expect($labrador->especieCatalogo->clave)->toBe('perro')
        ->and($labrador->razaCatalogo->nombre)->toBe('Labrador Retriever')
        ->and(DB::table('mascotas')->where('id', $labrador->id)->value('updated_at'))->toBe($actualizadoAntes);
    expect($textoLibre->refresh()->especie_id)->not->toBeNull()
        ->and($textoLibre->raza_id)->toBeNull()
        ->and($textoLibre->raza)->toBe('Criollo de rancho');
});

it('sincroniza especie_id y raza_id al guardar el texto de la mascota', function (): void {
    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    $mascota = MascotaFactory::new()->create(['especie' => 'gato', 'raza' => 'siames']);
    expect($mascota->razaCatalogo->nombre)->toBe('Siamés');

    $mascota->update(['especie' => 'gallina', 'raza' => 'Sedosa (Silkie)']);
    expect($mascota->refresh()->especieCatalogo->clave)->toBe('gallina')
        ->and($mascota->razaCatalogo->nombre)->toBe('Sedosa (Silkie)');

    $mascota->update(['raza' => 'Gallina de patio']);
    expect($mascota->refresh()->raza_id)->toBeNull()
        ->and($mascota->especie_id)->toBe(Especie::query()->where('clave', 'gallina')->value('id'));
});
