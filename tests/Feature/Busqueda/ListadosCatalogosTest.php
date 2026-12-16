<?php

use App\Models\Especialidad;
use App\Models\Proveedor;
use App\Models\Role;
use App\Models\User;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    Vite::useHotFile(storage_path('framework/testing-vite.hot'));
    $this->admin = User::factory()->create([
        'role_id' => Role::query()->create(['nombre' => 'Administrador'])->id,
        'estado' => 'activo',
    ]);
});

/**
 * Nombres del paginador que recibió la vista, en orden.
 *
 * @return list<string>
 */
function nombresDelListado($respuesta, string $variable, string $columna = 'nombre'): array
{
    return collect($respuesta->viewData($variable)->items())->pluck($columna)->all();
}

test('mascotas: busca sin acentos y filtra por especie, sexo y raza', function () {
    MascotaFactory::new()->create(['nombre' => 'Ñoño', 'especie' => 'perro', 'sexo' => 'macho', 'raza' => 'Pastor Alemán']);
    MascotaFactory::new()->create(['nombre' => 'Michi', 'especie' => 'gato', 'sexo' => 'hembra', 'raza' => 'Siamés']);
    MascotaFactory::new()->create(['nombre' => 'Rocky', 'especie' => 'perro', 'sexo' => 'hembra', 'raza' => 'Labrador']);

    $this->actingAs($this->admin);

    expect(nombresDelListado($this->get(route('portal.mascotas.index', ['buscar' => 'nono'])), 'mascotas'))->toBe(['Ñoño'])
        ->and(nombresDelListado($this->get(route('portal.mascotas.index', ['especie' => 'perro'])), 'mascotas'))->toEqualCanonicalizing(['Ñoño', 'Rocky'])
        ->and(nombresDelListado($this->get(route('portal.mascotas.index', ['especie' => 'perro', 'sexo' => 'hembra'])), 'mascotas'))->toBe(['Rocky'])
        ->and(nombresDelListado($this->get(route('portal.mascotas.index', ['raza' => 'aleman'])), 'mascotas'))->toBe(['Ñoño'])
        ->and(nombresDelListado($this->get(route('portal.mascotas.index', ['sexo' => 'hembra', 'orden' => 'nombre_desc'])), 'mascotas'))->toBe(['Rocky', 'Michi']);
});

test('mascotas: entrega chips con la URL que quita cada filtro y conserva el resto', function () {
    $respuesta = $this->actingAs($this->admin)
        ->get(route('portal.mascotas.index', ['buscar' => 'max', 'especie' => 'gato', 'page' => 2]))
        ->assertOk()
        ->assertViewHas('ordenes')
        ->assertViewHas('opcionesPorPagina', [15, 30, 50]);

    $chips = collect($respuesta->viewData('chips'))->keyBy('campo');

    expect($chips->keys()->all())->toBe(['buscar', 'especie'])
        ->and($chips['especie']['valor'])->toBe('Gato')
        ->and($chips['especie']['url_quitar'])->toContain('buscar=max')->not->toContain('especie')->not->toContain('page')
        ->and($respuesta->viewData('filtros'))->toMatchArray(['buscar' => 'max', 'especie' => 'gato']);
});

test('los parámetros no admitidos se rechazan sin ampliar el listado', function (array $parametros, string $campo) {
    $this->actingAs($this->admin)
        ->get(route('portal.mascotas.index', $parametros))
        ->assertRedirect()
        ->assertSessionHasErrors($campo);
})->with([
    'especie desconocida' => [['especie' => 'dragon'], 'especie'],
    'orden desconocido' => [['orden' => 'id; drop table'], 'orden'],
    'tamaño de página fuera de lista' => [['por_pagina' => 1000], 'por_pagina'],
    'búsqueda demasiado larga' => [['buscar' => str_repeat('a', 101)], 'buscar'],
    'página absurda' => [['page' => 999999], 'page'],
]);

test('el tamaño de página admitido se respeta y la paginación conserva la consulta', function () {
    MascotaFactory::new()->count(31)->create(['especie' => 'ave']);

    $mascotas = $this->actingAs($this->admin)
        ->get(route('portal.mascotas.index', ['especie' => 'ave', 'por_pagina' => 30]))
        ->viewData('mascotas');

    expect($mascotas->perPage())->toBe(30)
        ->and($mascotas->nextPageUrl())->toContain('especie=ave')->toContain('por_pagina=30');
});

test('propietarios: filtra por estado y ordena por recientes', function () {
    PropietarioFactory::new()->create(['nombre' => 'Activo', 'created_at' => now()->subDay()]);
    PropietarioFactory::new()->inactivo()->create(['nombre' => 'Inactivo']);

    $this->actingAs($this->admin);

    expect(nombresDelListado($this->get(route('portal.propietarios.index', ['estado' => 'inactivo'])), 'propietarios'))->toBe(['Inactivo'])
        ->and(nombresDelListado($this->get(route('portal.propietarios.index', ['orden' => 'recientes'])), 'propietarios'))->toBe(['Inactivo', 'Activo']);
});

test('profesionales: filtra por especialidad y busca por cédula', function () {
    $cirugia = Especialidad::query()->create(['nombre' => 'Cirugía', 'activo' => true]);
    $conCirugia = ProfesionalFactory::new()->create(['nombre' => 'Laura', 'cedula_profesional' => '12345678']);
    $conCirugia->especialidades()->attach($cirugia);
    ProfesionalFactory::new()->create(['nombre' => 'Pablo', 'cedula_profesional' => '87654321']);

    $this->actingAs($this->admin);
    $respuesta = $this->get(route('portal.profesionales.index', ['especialidad_id' => $cirugia->id]));

    expect(nombresDelListado($respuesta, 'profesionales'))->toBe(['Laura'])
        ->and(collect($respuesta->viewData('chips'))->firstWhere('campo', 'especialidad_id')['valor'])->toBe('Cirugía')
        ->and(nombresDelListado($this->get(route('portal.profesionales.index', ['buscar' => '8765'])), 'profesionales'))->toBe(['Pablo']);

    $this->get(route('portal.profesionales.index', ['especialidad_id' => 999]))->assertSessionHasErrors('especialidad_id');
});

test('servicios: ordena por precio', function () {
    ServicioFactory::new()->create(['nombre' => 'Caro', 'precio' => '900.00']);
    ServicioFactory::new()->create(['nombre' => 'Barato', 'precio' => '100.00']);

    $this->actingAs($this->admin);

    expect(nombresDelListado($this->get(route('portal.servicios.index', ['orden' => 'precio_asc'])), 'servicios'))->toBe(['Barato', 'Caro'])
        ->and(nombresDelListado($this->get(route('portal.servicios.index', ['orden' => 'precio_desc'])), 'servicios'))->toBe(['Caro', 'Barato']);
});

test('proveedores: busca por correo y filtra por estado', function () {
    Proveedor::query()->create(['nombre' => 'Distribuidora Norte', 'email' => 'ventas@norte.test', 'estado' => 'activo']);
    Proveedor::query()->create(['nombre' => 'Farmacia Sur', 'email' => 'contacto@sur.test', 'estado' => 'inactivo']);

    $this->actingAs($this->admin);

    expect(nombresDelListado($this->get(route('portal.inventario.proveedores.index', ['buscar' => 'norte.test'])), 'proveedores'))->toBe(['Distribuidora Norte'])
        ->and(nombresDelListado($this->get(route('portal.inventario.proveedores.index', ['estado' => 'inactivo'])), 'proveedores'))->toBe(['Farmacia Sur']);
});

test('especialidades: filtra por estado', function () {
    Especialidad::query()->create(['nombre' => 'Dermatología', 'activo' => true]);
    Especialidad::query()->create(['nombre' => 'Exótico', 'activo' => false]);

    expect(nombresDelListado($this->actingAs($this->admin)->get(route('portal.especialidades.index', ['estado' => 'inactivos'])), 'especialidades'))->toBe(['Exótico']);
});

test('usuarios: busca sin acentos y ordena por nombre descendente', function () {
    User::factory()->create(['name' => 'Íñigo Pérez', 'role_id' => $this->admin->role_id]);

    $this->actingAs($this->admin);

    expect(nombresDelListado($this->get(route('portal.usuarios.index', ['buscar' => 'inigo perez'])), 'usuarios', 'name'))->toBe(['Íñigo Pérez']);
});

test('un filtro no válido regresa a la misma lista sin ese parámetro y conserva los demás', function () {
    $respuesta = $this->actingAs($this->admin)
        ->from(route('portal.propietarios.index'))
        ->get(route('portal.mascotas.index', ['buscar' => 'max', 'especie' => 'dragon', 'page' => 3]));

    $respuesta->assertSessionHasErrors('especie');

    expect($respuesta->headers->get('Location'))->toBe(route('portal.mascotas.index', ['buscar' => 'max']));
});
