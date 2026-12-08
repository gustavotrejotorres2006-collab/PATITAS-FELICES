<?php

/**
 * Gestión de categorías de servicio desde el portal (solo Administrador;
 * el acceso por rol lo cubre `Autorizacion/MatrizRolesTest`).
 *
 * - Alta y edición con persistencia y auditoría sin valores.
 * - Nombre obligatorio y único.
 * - Un renombrado que cambia la clasificación quirúrgica
 *   (`CategoriaServicio::nombreEsQuirurgico()`) se rechaza si la categoría
 *   tiene servicios, incluidos los eliminados.
 * - Listado con búsqueda literal y número de servicios sin cargas diferidas.
 */

use App\Models\Auditoria;
use App\Models\CategoriaServicio;
use App\Models\User;
use App\Services\CategoriaServicioService;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Administrador autenticado para las peticiones de la prueba.
 */
function categoriaGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

/**
 * Crea una categoría con el nombre y estado indicados.
 */
function categoriaGestionCrear(string $nombre, bool $activo = true): CategoriaServicio
{
    return CategoriaServicio::query()->create(['nombre' => $nombre, 'activo' => $activo]);
}

describe('alta', function (): void {
    it('registra una categoría activa y audita solo los nombres de los campos', function (): void {
        $administrador = categoriaGestionAdministrador();

        $this->actingAs($administrador)
            ->post(route('portal.categorias-servicio.store'), ['nombre' => 'Estética canina'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.categorias-servicio.index'))
            ->assertSessionHas('success');

        $categoria = CategoriaServicio::query()->where('nombre', 'Estética canina')->sole();
        $auditoria = Auditoria::query()->where('accion', 'categoria_servicio_registrada')->sole();

        expect($categoria->activo)->toBeTrue()
            ->and($auditoria->entidad)->toBe('categoria_servicio')
            ->and($auditoria->entidad_id)->toBe($categoria->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->datos_anteriores)->toBeNull()
            ->and($auditoria->datos_nuevos)->toBe(['codigo' => null, 'campos' => ['nombre', 'activo']])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('Estética');
    });

    it('valida el nombre obligatorio y único', function (string $nombre, string $mensaje): void {
        categoriaGestionCrear('Consultas');

        $this->actingAs(categoriaGestionAdministrador())
            ->from(route('portal.categorias-servicio.create'))
            ->post(route('portal.categorias-servicio.store'), ['nombre' => $nombre])
            ->assertRedirect(route('portal.categorias-servicio.create'))
            ->assertSessionHasErrors(['nombre' => $mensaje]);

        expect(CategoriaServicio::query()->count())->toBe(1);
    })->with([
        'vacío' => ['', 'El nombre de la categoría es obligatorio.'],
        'duplicado' => ['Consultas', 'Ya existe una categoría con ese nombre.'],
    ]);
});

describe('edición', function (): void {
    it('actualiza el nombre y el estado y audita los campos cambiados', function (): void {
        $categoria = categoriaGestionCrear('Baño');

        $this->actingAs(categoriaGestionAdministrador())
            ->put(route('portal.categorias-servicio.update', $categoria), ['nombre' => 'Baño y corte', 'activo' => '0'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.categorias-servicio.index'));

        $auditoria = Auditoria::query()->where('accion', 'categoria_servicio_actualizada')->sole();

        expect($categoria->fresh()->only(['nombre', 'activo']))->toBe(['nombre' => 'Baño y corte', 'activo' => false])
            ->and($auditoria->entidad_id)->toBe($categoria->id)
            ->and($auditoria->datos_nuevos)->toBe(['campos' => ['nombre', 'activo']]);
    });

    it('permite conservar su propio nombre sin registrar auditoría', function (): void {
        $categoria = categoriaGestionCrear('Consultas');

        $this->actingAs(categoriaGestionAdministrador())
            ->put(route('portal.categorias-servicio.update', $categoria), ['nombre' => 'Consultas', 'activo' => '1'])
            ->assertSessionHasNoErrors();

        expect(Auditoria::query()->where('accion', 'categoria_servicio_actualizada')->exists())->toBeFalse();
    });

    it('rechaza un renombrado que cambia la clasificación quirúrgica si la categoría tiene servicios', function (string $actual, string $nuevo, bool $servicioEliminado): void {
        $categoria = categoriaGestionCrear($actual);
        $servicio = ServicioFactory::new()->create(['categoria_id' => $categoria->id]);

        if ($servicioEliminado) {
            $servicio->delete();
        }

        $this->actingAs(categoriaGestionAdministrador())
            ->from(route('portal.categorias-servicio.edit', $categoria))
            ->put(route('portal.categorias-servicio.update', $categoria), ['nombre' => $nuevo])
            ->assertRedirect(route('portal.categorias-servicio.edit', $categoria))
            ->assertSessionHasErrors(['nombre' => CategoriaServicioService::MENSAJE_CAMBIO_QUIRURGICO]);

        expect($categoria->fresh()->nombre)->toBe($actual)
            ->and(Auditoria::query()->where('accion', 'categoria_servicio_actualizada')->exists())->toBeFalse();
    })->with([
        'deja de ser quirúrgica' => ['Cirugía', 'Procedimientos', false],
        'pasa a ser quirúrgica' => ['Procedimientos', 'Cirugías menores', false],
        'con un servicio eliminado' => ['Cirugía', 'Procedimientos', true],
    ]);

    it('permite renombrar si la clasificación quirúrgica no cambia o la categoría no tiene servicios', function (string $actual, string $nuevo, bool $conServicio): void {
        $categoria = categoriaGestionCrear($actual);

        if ($conServicio) {
            ServicioFactory::new()->create(['categoria_id' => $categoria->id]);
        }

        $this->actingAs(categoriaGestionAdministrador())
            ->put(route('portal.categorias-servicio.update', $categoria), ['nombre' => $nuevo])
            ->assertSessionHasNoErrors();

        expect($categoria->fresh()->nombre)->toBe($nuevo);
    })->with([
        'sigue siendo quirúrgica' => ['Cirugía', 'CIRUGÍA mayor', true],
        'sigue sin ser quirúrgica' => ['Consultas', 'Consultas generales', true],
        'sin servicios' => ['Cirugía', 'Procedimientos', false],
    ]);
});

describe('listado', function (): void {
    it('muestra cada categoría con su número de servicios sin cargas diferidas', function (): void {
        $consultas = categoriaGestionCrear('Consultas');
        categoriaGestionCrear('Cirugía', false);
        ServicioFactory::new()->count(2)->create(['categoria_id' => $consultas->id]);

        $this->actingAs(categoriaGestionAdministrador())
            ->get(route('portal.categorias-servicio.index'))
            ->assertOk()
            ->assertSeeInOrder(['Cirugía', '0 servicios · Inactiva · Quirúrgica', 'Consultas', '2 servicios · Activa']);
    });

    it('busca el término como texto literal', function (string $termino, array $esperados): void {
        categoriaGestionCrear('Descuento 100%');
        categoriaGestionCrear('Corte_baño');
        categoriaGestionCrear('Consultas');

        $this->actingAs(categoriaGestionAdministrador())
            ->get(route('portal.categorias-servicio.index', ['buscar' => $termino]))
            ->assertOk()
            ->assertViewHas('categorias', fn (LengthAwarePaginator $paginador): bool => $paginador->getCollection()->pluck('nombre')->all() === $esperados);
    })->with([
        'porcentaje' => ['%', ['Descuento 100%']],
        'guion bajo' => ['_', ['Corte_baño']],
        'texto' => ['consul', ['Consultas']],
    ]);
});
