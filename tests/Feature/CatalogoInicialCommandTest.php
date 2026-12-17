<?php

use App\Models\Auditoria;
use App\Models\CategoriaProducto;
use App\Models\CategoriaServicio;
use App\Models\DatosEjemploRegistro;
use App\Models\Producto;
use App\Models\Servicio;
use App\Services\CatalogoInicialService;
use Database\Factories\ServicioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Crea un directorio temporal con el catálogo real y una sola fotografía
 * (`pelota.webp`) para comprobar la copia sin depender de las fotos del
 * repositorio.
 */
beforeEach(function (): void {
    Storage::fake('public');

    $this->catalogo = require database_path('data/catalogo-inicial/catalogo.php');
    $this->directorioCatalogo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'catalogo-inicial-'.Str::uuid();
    File::ensureDirectoryExists($this->directorioCatalogo.DIRECTORY_SEPARATOR.'fotos');
    File::copy(database_path('data/catalogo-inicial/catalogo.php'), $this->directorioCatalogo.DIRECTORY_SEPARATOR.'catalogo.php');
    File::put($this->directorioCatalogo.DIRECTORY_SEPARATOR.'fotos'.DIRECTORY_SEPARATOR.'pelota.webp', 'contenido-webp');

    app()->when(CatalogoInicialService::class)
        ->needs('$directorioCatalogo')
        ->give($this->directorioCatalogo);
});

afterEach(function (): void {
    File::deleteDirectory($this->directorioCatalogo);
});

it('carga el catálogo completo publicado en la tienda y sin marcarlo como dato de ejemplo', function (): void {
    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain(sprintf(
            'Se crearon %d categorías de servicio, %d servicios, %d categorías de producto y %d productos (1 con fotografía).',
            count($this->catalogo['categorias_servicio']),
            count($this->catalogo['servicios']),
            count($this->catalogo['categorias_productos']),
            count($this->catalogo['productos']),
        ))
        ->assertSuccessful();

    expect(Servicio::query()->count())->toBe(count($this->catalogo['servicios']));
    expect(Producto::query()->count())->toBe(count($this->catalogo['productos']));
    expect(Producto::query()->where('publicado_tienda', true)->where('venta_publico', true)->where('uso_interno', false)->whereNotNull('descripcion_tienda')->count())
        ->toBe(count($this->catalogo['productos']));
    expect(DatosEjemploRegistro::query()->count())->toBe(0);

    $pelota = Producto::query()->where('codigo', 'TDA-JUG-001')->sole();
    expect($pelota->foto_path)->toBe('productos/catalogo/pelota.webp');
    Storage::disk('public')->assertExists('productos/catalogo/pelota.webp');
    expect(Producto::query()->where('codigo', 'TDA-JUG-002')->value('foto_path'))->toBeNull();

    expect(Auditoria::query()->where('accion', 'catalogo_inicial_cargado')->count())->toBe(1);
});

it('no duplica nada ni sobrescribe los cambios de la clínica en una segunda carga', function (): void {
    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();
    Producto::query()->where('codigo', 'TDA-JUG-001')->update(['precio_venta' => '120.00']);
    Servicio::query()->where('codigo', 'SRV-CON-001')->update(['precio' => '480.00']);

    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain('El catálogo inicial ya estaba completo; no se creó nada.')
        ->assertSuccessful();

    expect(Producto::query()->count())->toBe(count($this->catalogo['productos']));
    expect(Servicio::query()->count())->toBe(count($this->catalogo['servicios']));
    expect(Producto::query()->where('codigo', 'TDA-JUG-001')->value('precio_venta'))->toBe('120.00');
    expect(Servicio::query()->where('codigo', 'SRV-CON-001')->value('precio'))->toBe('480.00');
    expect(Auditoria::query()->where('accion', 'catalogo_inicial_cargado')->count())->toBe(1);
});

it('reutiliza categorías con otras mayúsculas o acentos y respeta servicios existentes o dados de baja', function (): void {
    $categoria = CategoriaServicio::query()->create(['nombre' => 'vacunacion', 'activo' => true]);
    ServicioFactory::new()->create(['codigo' => 'PROPIO-1', 'nombre' => 'CONSULTA GENERAL']);
    ServicioFactory::new()->create(['codigo' => 'PROPIO-2', 'nombre' => 'Corte de uñas'])->delete();

    $this->artisan('catalogo-inicial:cargar')->assertSuccessful();

    expect(CategoriaServicio::query()->where('nombre', 'like', 'vacunaci%')->pluck('id')->all())->toBe([$categoria->id]);
    expect(Servicio::query()->where('codigo', 'SRV-VAC-001')->value('categoria_id'))->toBe($categoria->id);
    expect(Servicio::query()->whereIn('codigo', ['SRV-CON-001', 'SRV-EST-006'])->withTrashed()->exists())->toBeFalse();
    expect(Servicio::onlyTrashed()->where('codigo', 'PROPIO-2')->exists())->toBeTrue();
});

it('crea el catálogo aunque haya datos de ejemplo con los mismos nombres y lo conserva al borrarlos', function (): void {
    $rutaCredenciales = sys_get_temp_dir().DIRECTORY_SEPARATOR.'credenciales-catalogo-'.Str::uuid().'.json';

    try {
        $this->artisan('datos-ejemplo:cargar', ['--salida' => $rutaCredenciales])->assertSuccessful();
        expect(Servicio::query()->where('nombre', 'Consulta general')->count())->toBe(1);

        $this->artisan('catalogo-inicial:cargar')->assertSuccessful();
        expect(Servicio::query()->where('nombre', 'Consulta general')->count())->toBe(2);

        $this->artisan('datos-ejemplo:borrar')->assertSuccessful();
    } finally {
        File::delete($rutaCredenciales);
    }

    expect(Servicio::query()->count())->toBe(count($this->catalogo['servicios']));
    expect(Producto::query()->count())->toBe(count($this->catalogo['productos']));
    expect(CategoriaProducto::query()->count())->toBe(count($this->catalogo['categorias_productos']));
    expect(Servicio::query()->where('nombre', 'Consulta general')->value('codigo'))->toBe('SRV-CON-001');
});

it('publica la fotografía con créditos de cada producto del catálogo del repositorio', function (): void {
    app()->when(CatalogoInicialService::class)
        ->needs('$directorioCatalogo')
        ->give(database_path('data/catalogo-inicial'));
    $creditos = File::get(database_path('data/catalogo-inicial/CREDITOS.md'));

    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain(sprintf('productos (%d con fotografía).', count($this->catalogo['productos'])))
        ->assertSuccessful();

    foreach ($this->catalogo['productos'] as $producto) {
        expect($creditos)->toContain('`'.$producto['foto'].'`');
        Storage::disk('public')->assertExists('productos/catalogo/'.$producto['foto']);
    }
});

it('exige --force y confirmación en producción', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    $this->artisan('catalogo-inicial:cargar')
        ->expectsOutputToContain('requiere la opción --force')
        ->assertFailed();

    $this->artisan('catalogo-inicial:cargar', ['--force' => true])
        ->expectsConfirmation('Se crearán en PRODUCCIÓN las categorías, servicios, productos y catálogos de clasificación que falten. ¿Deseas continuar?', 'no')
        ->assertFailed();

    expect(Producto::query()->count())->toBe(0);

    $this->artisan('catalogo-inicial:cargar', ['--force' => true])
        ->expectsConfirmation('Se crearán en PRODUCCIÓN las categorías, servicios, productos y catálogos de clasificación que falten. ¿Deseas continuar?', 'yes')
        ->assertSuccessful();

    expect(Producto::query()->count())->toBe(count($this->catalogo['productos']));
});
