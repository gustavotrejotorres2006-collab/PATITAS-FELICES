<?php

/**
 * Correcciones de seguridad de baja severidad en recepción:
 *
 * - Las búsquedas (`Propietario::buscar`, JSON `portal.citas.propietarios.buscar`,
 *   `citas.create?buscar_propietario=`, filtros de `propietarios.index` y
 *   `mascotas.index`) tratan `%`, `_` y `\` como texto literal.
 * - Las ediciones de propietario y mascota se auditan con los nombres de los
 *   campos cambiados (`propietario_actualizado` / `mascota_actualizada`), sin
 *   valores ni `updated_at`, y no se auditan si no hubo cambios.
 * - `CitaService::schedule()` rechaza una mascota inactiva.
 * - `User::esAdministrador()` compara el rol sin distinguir mayúsculas.
 * - Las vistas sin `$puedeEditar` no ofrecen edición y la navegación no muestra
 *   enlaces a un rol desconocido.
 */

use App\Models\Auditoria;
use App\Models\Mascota;
use App\Models\Propietario;
use App\Services\CitaService;
use Carbon\CarbonImmutable;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

/**
 * Propietarios cuyos apellidos contienen `%`, `_` y `\`, más uno sin comodines.
 *
 * @return array<string, Propietario>
 */
function seguridadPropietariosConComodines(): array
{
    return [
        'porcentaje' => PropietarioFactory::new()->create(['nombre' => 'Dora', 'apellido' => 'Cien 100% fiel', 'email' => 'dora@example.test']),
        'guion_bajo' => PropietarioFactory::new()->create(['nombre' => 'Pedro', 'apellido' => 'Sin_guion', 'email' => 'pedro@example.test']),
        'barra' => PropietarioFactory::new()->create(['nombre' => 'Carlos', 'apellido' => 'Barra\\Invertida', 'email' => 'carlos@example.test']),
        'normal' => PropietarioFactory::new()->create(['nombre' => 'Norma', 'apellido' => 'Gomez', 'email' => 'norma@example.test']),
    ];
}

/**
 * Comprueba que el paginador de la vista contiene exactamente los modelos indicados.
 *
 * @param  list<int>  $ids
 */
function seguridadPaginadorConIds(array $ids): Closure
{
    return fn (LengthAwarePaginator $paginador): bool => $paginador->getCollection()->modelKeys() === $ids;
}

describe('búsquedas con comodines literales', function (): void {
    it('busca los comodines como texto en el endpoint JSON', function (string $termino, ?string $esperado): void {
        $propietarios = seguridadPropietariosConComodines();

        $ids = collect($this->actingAs(UserFactory::new()->recepcionista()->create())
            ->getJson(route('portal.citas.propietarios.buscar', ['q' => $termino]))
            ->assertOk()
            ->json('data'))->pluck('id')->all();

        expect($ids)->toBe($esperado === null ? [] : [$propietarios[$esperado]->id]);
    })->with([
        'dos porcentajes no devuelven todo' => ['%%', null],
        'dos guiones bajos no devuelven todo' => ['__', null],
        'porcentaje literal' => ['0%', 'porcentaje'],
        'guion bajo literal' => ['n_g', 'guion_bajo'],
        'barra invertida literal' => ['a\\I', 'barra'],
    ]);

    it('busca los comodines como texto en el listado de propietarios', function (): void {
        $propietarios = seguridadPropietariosConComodines();
        $this->actingAs(UserFactory::new()->recepcionista()->create());

        $this->get(route('portal.propietarios.index', ['buscar' => '%%']))
            ->assertOk()
            ->assertViewHas('propietarios', seguridadPaginadorConIds([]));

        $this->get(route('portal.propietarios.index', ['buscar' => '0%']))
            ->assertOk()
            ->assertViewHas('propietarios', seguridadPaginadorConIds([$propietarios['porcentaje']->id]));
    });

    it('busca los comodines como texto en el listado de mascotas', function (): void {
        $propietarios = seguridadPropietariosConComodines();
        $deDora = MascotaFactory::new()->conPropietario($propietarios['porcentaje'])->create(['nombre' => 'Firu', 'microchip' => null]);
        $conGuion = MascotaFactory::new()->conPropietario($propietarios['normal'])->create(['nombre' => 'Rex_2', 'microchip' => null]);
        MascotaFactory::new()->conPropietario($propietarios['normal'])->create(['nombre' => 'Luna', 'microchip' => null]);
        $this->actingAs(UserFactory::new()->administrador()->create());

        $this->get(route('portal.mascotas.index', ['buscar' => '%%']))
            ->assertOk()
            ->assertViewHas('mascotas', seguridadPaginadorConIds([]));

        $this->get(route('portal.mascotas.index', ['buscar' => '0%']))
            ->assertViewHas('mascotas', seguridadPaginadorConIds([$deDora->id]));

        $this->get(route('portal.mascotas.index', ['buscar' => 'x_2']))
            ->assertViewHas('mascotas', seguridadPaginadorConIds([$conGuion->id]));
    });

    it('busca los comodines como texto en el buscador de la nueva cita', function (): void {
        $propietarios = seguridadPropietariosConComodines();
        $this->actingAs(UserFactory::new()->recepcionista()->create());

        $this->get(route('portal.citas.create', ['buscar_propietario' => '%%']))
            ->assertOk()
            ->assertViewHas('coincidenciasPropietario', fn (Collection $coincidencias): bool => $coincidencias->isEmpty());

        $this->get(route('portal.citas.create', ['buscar_propietario' => 'n_g']))
            ->assertViewHas('coincidenciasPropietario', fn (Collection $coincidencias): bool => $coincidencias->modelKeys() === [$propietarios['guion_bajo']->id]);
    });
});

describe('auditoría de ediciones', function (): void {
    it('audita la edición del propietario con los campos cambiados sin valores', function (): void {
        $propietario = PropietarioFactory::new()->create(['nombre' => 'Original', 'telefono' => '5500000000']);
        $administrador = UserFactory::new()->administrador()->create();
        $this->travel(5)->minutes();

        $this->actingAs($administrador)
            ->put(route('portal.propietarios.update', $propietario), [
                'nombre' => 'Nombre Editado',
                'telefono' => '5511112222',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $auditoria = Auditoria::query()->sole();
        $registro = (string) Auditoria::query()->whereKey($auditoria->id)->toBase()->value('datos_nuevos');

        expect($auditoria->accion)->toBe('propietario_actualizado')
            ->and($auditoria->entidad)->toBe('propietario')
            ->and($auditoria->entidad_id)->toBe($propietario->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->datos_anteriores)->toBeNull()
            ->and(array_keys($auditoria->datos_nuevos))->toBe(['campos'])
            ->and($auditoria->datos_nuevos['campos'])->toEqualCanonicalizing(['nombre', 'telefono'])
            ->and($registro)->not->toContain('Nombre Editado')
            ->and($registro)->not->toContain('5511112222')
            ->and($registro)->not->toContain('updated_at');
    });

    it('no audita la edición del propietario sin cambios', function (): void {
        $propietario = PropietarioFactory::new()->create(['nombre' => 'Igual']);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.propietarios.update', $propietario), ['nombre' => 'Igual'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.propietarios.show', $propietario));

        $this->assertDatabaseCount('auditoria', 0);
    });

    it('audita la edición de la mascota con los campos cambiados sin valores', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create(['nombre' => 'Max', 'especie' => 'perro', 'esterilizado' => false]);
        $administrador = UserFactory::new()->administrador()->create();
        $this->travel(5)->minutes();

        $this->actingAs($administrador)
            ->put(route('portal.mascotas.update', $mascota), [
                'nombre' => 'Rocky',
                'especie' => 'perro',
                'esterilizado' => '1',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.mascotas.show', $mascota));

        $auditoria = Auditoria::query()->sole();
        $registro = (string) Auditoria::query()->whereKey($auditoria->id)->toBase()->value('datos_nuevos');

        expect($auditoria->accion)->toBe('mascota_actualizada')
            ->and($auditoria->entidad)->toBe('mascota')
            ->and($auditoria->entidad_id)->toBe($mascota->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and(array_keys($auditoria->datos_nuevos))->toBe(['campos'])
            ->and($auditoria->datos_nuevos['campos'])->toEqualCanonicalizing(['nombre', 'esterilizado'])
            ->and($registro)->not->toContain('Rocky')
            ->and($registro)->not->toContain('updated_at');
    });

    it('no audita la edición de la mascota sin cambios', function (): void {
        $mascota = MascotaFactory::new()->conPropietario()->create(['nombre' => 'Max', 'especie' => 'perro', 'esterilizado' => false]);

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->put(route('portal.mascotas.update', $mascota), ['nombre' => 'Max', 'especie' => 'perro'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.mascotas.show', $mascota));

        $this->assertDatabaseCount('auditoria', 0);
    });
});

it('rechaza en CitaService::schedule una mascota inactiva', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
    $mascota = MascotaFactory::new()->conPropietario()->create();
    Mascota::query()->whereKey($mascota->id)->update(['estado' => 'inactivo']);

    $agendar = fn () => app(CitaService::class)->schedule(
        $mascota,
        $mascota->propietarios()->firstOrFail(),
        ProfesionalFactory::new()->create(),
        new Collection([ServicioFactory::new()->duracion(30)->create()]),
        CarbonImmutable::parse('2026-12-01 10:00'),
        false,
        null,
        UserFactory::new()->recepcionista()->create()->id,
    );

    try {
        $agendar();
        $errores = [];
    } catch (ValidationException $excepcion) {
        $errores = $excepcion->errors();
    }

    expect($errores)->toBe(['mascota_id' => ['La mascota seleccionada ya no está activa.']]);
    $this->assertDatabaseCount('citas', 0);
});

it('identifica al Administrador sin distinguir mayúsculas', function (?string $rol, bool $esperado): void {
    $usuario = $rol === null
        ? UserFactory::new()->create(['role_id' => null])
        : UserFactory::new()->conRol($rol)->create();

    expect($usuario->esAdministrador())->toBe($esperado);
})->with([
    'Administrador' => ['Administrador', true],
    'en minúsculas' => ['administrador', true],
    'en mayúsculas' => ['ADMINISTRADOR', true],
    'Recepcionista' => ['Recepcionista', false],
    'nombre parecido' => ['Administradora', false],
    'sin rol' => [null, false],
]);

describe('vistas sin permiso explícito de edición', function (): void {
    it('no muestra la edición en las fichas si no se indica $puedeEditar', function (): void {
        $propietario = PropietarioFactory::new()->conMascotas()->create();
        $mascota = $propietario->mascotas()->firstOrFail();
        $this->actingAs(UserFactory::new()->administrador()->create());

        $this->view('portal.propietarios.show', ['propietario' => $propietario->load('mascotas')])
            ->assertSee($propietario->codigo)
            ->assertDontSee(route('portal.propietarios.edit', $propietario), false);

        $this->view('portal.mascotas.show', ['mascota' => $mascota->load('propietarios')])
            ->assertSee($mascota->nombre)
            ->assertDontSee(route('portal.mascotas.edit', $mascota), false);
    });

    it('no muestra enlaces de navegación a un rol desconocido', function (): void {
        $this->actingAs(UserFactory::new()->conRol('Auditor')->create())
            ->view('portal.partials.navigation')
            ->assertDontSee('href=', false);
    });

    it('muestra la navegación de un rol conocido', function (): void {
        $this->actingAs(UserFactory::new()->recepcionista()->create())
            ->view('portal.partials.navigation')
            ->assertSee(route('portal.citas.index'), false)
            ->assertSee(route('portal.propietarios.index'), false)
            ->assertDontSee('href="'.route('portal.dashboard').'"', false);
    });
});
