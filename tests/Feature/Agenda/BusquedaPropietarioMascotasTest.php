<?php

/**
 * Endpoints JSON del formulario guiado de nueva cita (`AgendaClienteController`):
 *
 * - `GET portal.citas.propietarios.buscar?q=`: propietarios activos que coinciden por
 *   código, nombre, apellido, teléfono o correo; `q` exige entre 2 y 100 caracteres.
 * - `GET portal.citas.propietarios.mascotas/{propietario}`: mascotas activas con
 *   vínculo activo del propietario; 404 si el propietario no está activo.
 *
 * Ambos aplican `throttle:60,1`. Los permisos por rol los cubre `Autorizacion/MatrizRolesTest`.
 */

use App\Models\Propietario;
use Database\Factories\MascotaFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Propietario activo con datos fijos para buscar por cada campo.
 */
function busquedaPropietarioBuscado(): Propietario
{
    return PropietarioFactory::new()->create([
        'codigo' => 'P-BUSCADO-77',
        'nombre' => 'Leocadia',
        'apellido' => 'Zubizarreta',
        'telefono' => '5598761234',
        'email' => 'leocadia.zubi@example.test',
    ]);
}

it('busca propietarios activos por cada campo y devuelve su forma pública', function (string $rol, string $termino): void {
    $propietario = busquedaPropietarioBuscado();
    PropietarioFactory::new()->create(['nombre' => 'Otro', 'apellido' => 'Distinto']);

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->getJson(route('portal.citas.propietarios.buscar', ['q' => $termino]))
        ->assertOk()
        ->assertExactJson([
            'data' => [[
                'id' => $propietario->id,
                'codigo' => 'P-BUSCADO-77',
                'nombre_completo' => 'Leocadia Zubizarreta',
                'telefono' => '5598761234',
            ]],
        ]);
})->with(['Recepcionista', 'Administrador'])->with([
    'código' => 'BUSCADO-77',
    'nombre' => 'Leocad',
    'apellido' => 'Zubiza',
    'teléfono' => '98761',
    'correo' => 'zubi@example',
]);

it('excluye de la búsqueda a los propietarios inactivos', function (): void {
    $activo = PropietarioFactory::new()->create(['nombre' => 'Coincidente']);
    PropietarioFactory::new()->inactivo()->create(['nombre' => 'Coincidente']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.buscar', ['q' => 'Coincid']))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $activo->id);
});

it('limita la búsqueda a 20 propietarios', function (): void {
    PropietarioFactory::new()->count(21)->create(['nombre' => 'Coincidente']);

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.buscar', ['q' => 'Coincid']))
        ->assertOk()
        ->assertJsonCount(20, 'data');
});

it('valida el término de búsqueda', function (array $consulta): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.buscar', $consulta))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('q');
})->with([
    'sin q' => [[]],
    'q vacía' => [['q' => '']],
    'un carácter' => [['q' => 'a']],
    '101 caracteres' => [['q' => str_repeat('a', 101)]],
]);

it('acepta términos de 2 y de 100 caracteres', function (int $longitud): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.buscar', ['q' => str_repeat('a', $longitud)]))
        ->assertOk()
        ->assertJsonStructure(['data']);
})->with([2, 100]);

it('devuelve como dato JSON un nombre con etiquetas HTML', function (): void {
    PropietarioFactory::new()->create(['nombre' => '<script>alert(1)</script>', 'apellido' => 'Intruso']);

    $respuesta = $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.buscar', ['q' => 'Intruso']))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/json')
        ->assertJsonPath('data.0.nombre_completo', '<script>alert(1)</script> Intruso');

    expect($respuesta->getContent())->toContain('"<script>alert(1)<\/script> Intruso"');
});

it('lista solo las mascotas activas con vínculo activo del propietario, ordenadas por nombre', function (string $rol): void {
    $propietario = PropietarioFactory::new()->create();
    $bruno = MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => 'Bruno', 'raza' => 'Beagle']);
    $abril = MascotaFactory::new()->gato()->conPropietario($propietario)->create(['nombre' => 'Abril']);
    MascotaFactory::new()->inactivo()->conPropietario($propietario)->create();
    MascotaFactory::new()->conPropietario($propietario)->create()->delete();
    MascotaFactory::new()->conVinculoInactivo($propietario)->create();
    MascotaFactory::new()->conPropietario(PropietarioFactory::new()->create())->create();

    $this->actingAs(UserFactory::new()->conRol($rol)->create())
        ->getJson(route('portal.citas.propietarios.mascotas', $propietario))
        ->assertOk()
        ->assertExactJson([
            'data' => [
                ['id' => $abril->id, 'nombre' => 'Abril', 'especie' => 'gato', 'raza' => 'Doméstico de pelo corto'],
                ['id' => $bruno->id, 'nombre' => 'Bruno', 'especie' => 'perro', 'raza' => 'Beagle'],
            ],
        ]);
})->with(['Recepcionista', 'Administrador']);

it('devuelve una lista vacía si el propietario no tiene mascotas activas', function (): void {
    $propietario = PropietarioFactory::new()->create();
    MascotaFactory::new()->inactivo()->conPropietario($propietario)->create();

    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.mascotas', $propietario))
        ->assertOk()
        ->assertExactJson(['data' => []]);
});

it('responde 404 a las mascotas de un propietario inactivo o inexistente', function (Closure $propietario): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->getJson(route('portal.citas.propietarios.mascotas', $propietario()))
        ->assertNotFound()
        ->assertJsonMissingPath('data');
})->with([
    'inactivo' => [fn (): int => PropietarioFactory::new()->inactivo()->conMascotas()->create()->id],
    'inexistente' => [fn (): int => 999_999],
]);

it('devuelve como dato JSON y escapa en el HTML el nombre de una mascota con etiquetas', function (): void {
    $propietario = PropietarioFactory::new()->create();
    MascotaFactory::new()->conPropietario($propietario)->create(['nombre' => '<img src=x onerror=alert(1)>']);
    $usuario = UserFactory::new()->recepcionista()->create();

    $this->actingAs($usuario)
        ->getJson(route('portal.citas.propietarios.mascotas', $propietario))
        ->assertOk()
        ->assertJsonPath('data.0.nombre', '<img src=x onerror=alert(1)>');

    $this->get(route('portal.citas.create', ['propietario_id' => $propietario->id]))
        ->assertOk()
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
        ->assertDontSee('<img src=x onerror=alert(1)>', false);
});

it('limita a 60 peticiones por minuto los endpoints JSON', function (): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create());
    $url = route('portal.citas.propietarios.buscar', ['q' => 'Ana']);

    for ($peticion = 1; $peticion <= 60; $peticion++) {
        $this->getJson($url)->assertOk();
    }

    $this->getJson($url)->assertTooManyRequests();
});
