<?php

/**
 * Gestión del catálogo de servicios desde el portal (solo Administrador; el
 * acceso por rol lo cubre `Autorizacion/MatrizRolesTest`).
 *
 * - Alta y edición con persistencia, código normalizado y auditoría sin valores.
 * - Validaciones de código (único también frente a eliminados), duración,
 *   precio y categoría activa (salvo la categoría actual del servicio).
 * - Editar precio o duración no altera `cita_servicios` ni `citas.fin`.
 * - Un servicio desactivado deja de ofrecerse y de aceptarse en la agenda,
 *   pero las citas antiguas lo siguen mostrando.
 * - Cambiar la clasificación quirúrgica se rechaza con citas próximas.
 * - Listado con filtros y conteo de citas sin cargas diferidas.
 */

use App\Models\Auditoria;
use App\Models\CategoriaServicio;
use App\Models\Servicio;
use App\Models\User;
use App\Services\RegistroCitaService;
use App\Services\ServicioService;
use Carbon\CarbonImmutable;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Database\Factories\ServicioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Vite;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-25 07:00:00'));
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Administrador autenticado para las peticiones de la prueba.
 */
function servicioGestionAdministrador(): User
{
    return UserFactory::new()->administrador()->create();
}

/**
 * Crea una categoría con el nombre y estado indicados.
 */
function servicioGestionCategoria(string $nombre, bool $activo = true): CategoriaServicio
{
    return CategoriaServicio::query()->create(['nombre' => $nombre, 'activo' => $activo]);
}

/**
 * Datos válidos del formulario de servicio.
 *
 * @param  array<string, mixed>  $cambios
 * @return array<string, mixed>
 */
function servicioGestionDatos(array $cambios = []): array
{
    return array_merge([
        'codigo' => 'VAC-01',
        'nombre' => 'Vacuna antirrábica',
        'descripcion' => 'Aplicación anual.',
        'categoria_id' => null,
        'duracion_minutos' => 15,
        'precio' => '250.50',
    ], $cambios);
}

describe('alta', function (): void {
    it('registra un servicio activo con el código normalizado y audita solo los campos', function (): void {
        $administrador = servicioGestionAdministrador();
        $categoria = servicioGestionCategoria('Vacunas');

        $this->actingAs($administrador)
            ->post(route('portal.servicios.store'), servicioGestionDatos([
                'codigo' => ' vac - 01 ',
                'categoria_id' => $categoria->id,
                'requiere_atencion' => '0',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.servicios.index'))
            ->assertSessionHas('success');

        $servicio = Servicio::query()->where('codigo', 'VAC-01')->sole();
        $auditoria = Auditoria::query()->where('accion', 'servicio_registrado')->sole();

        expect($servicio->only(['nombre', 'descripcion', 'categoria_id', 'duracion_minutos', 'precio', 'activo', 'requiere_atencion']))->toBe([
            'nombre' => 'Vacuna antirrábica',
            'descripcion' => 'Aplicación anual.',
            'categoria_id' => $categoria->id,
            'duracion_minutos' => 15,
            'precio' => '250.50',
            'activo' => true,
            'requiere_atencion' => true,
        ])
            ->and($auditoria->entidad)->toBe('servicio')
            ->and($auditoria->entidad_id)->toBe($servicio->id)
            ->and($auditoria->user_id)->toBe($administrador->id)
            ->and($auditoria->datos_nuevos)->toBe([
                'codigo' => 'VAC-01',
                'campos' => ['codigo', 'nombre', 'descripcion', 'categoria_id', 'duracion_minutos', 'precio', 'activo'],
            ])
            ->and(json_encode($auditoria->datos_nuevos))->not->toContain('250');
    });

    it('rechaza datos no válidos', function (array $cambios, string $campo): void {
        $this->actingAs(servicioGestionAdministrador())
            ->from(route('portal.servicios.create'))
            ->post(route('portal.servicios.store'), servicioGestionDatos($cambios))
            ->assertRedirect(route('portal.servicios.create'))
            ->assertSessionHasErrors($campo);

        expect(Servicio::withTrashed()->where('codigo', 'VAC-01')->exists())->toBeFalse();
    })->with([
        'código vacío' => [['codigo' => '   '], 'codigo'],
        'código de más de 50 caracteres' => [['codigo' => str_repeat('A', 51)], 'codigo'],
        'nombre vacío' => [['nombre' => ''], 'nombre'],
        'duración menor que 5' => [['duracion_minutos' => 0], 'duracion_minutos'],
        'duración mayor que 480' => [['duracion_minutos' => 485], 'duracion_minutos'],
        'duración no múltiplo de 5' => [['duracion_minutos' => 32], 'duracion_minutos'],
        'precio negativo' => [['precio' => '-1'], 'precio'],
        'precio con tres decimales' => [['precio' => '10.555'], 'precio'],
        'categoría inexistente' => [['categoria_id' => 999], 'categoria_id'],
    ]);

    it('rechaza un código ya usado, también por un servicio eliminado', function (bool $eliminado): void {
        $existente = ServicioFactory::new()->create(['codigo' => 'VAC-01']);

        if ($eliminado) {
            $existente->delete();
        }

        $this->actingAs(servicioGestionAdministrador())
            ->post(route('portal.servicios.store'), servicioGestionDatos(['codigo' => 'vac-01']))
            ->assertSessionHasErrors(['codigo' => 'Ya existe un servicio con ese código (incluidos los dados de baja).']);

        expect(Servicio::withTrashed()->count())->toBe(1);
    })->with(['activo' => false, 'eliminado' => true]);

    it('rechaza una categoría inactiva', function (): void {
        $inactiva = servicioGestionCategoria('Estética', false);

        $this->actingAs(servicioGestionAdministrador())
            ->post(route('portal.servicios.store'), servicioGestionDatos(['categoria_id' => $inactiva->id]))
            ->assertSessionHasErrors(['categoria_id' => 'La categoría seleccionada no existe o está inactiva.']);

        expect(Servicio::query()->count())->toBe(0);
    });
});

describe('edición', function (): void {
    it('actualiza el servicio y audita solo los nombres de los campos cambiados', function (): void {
        $servicio = ServicioFactory::new()->create(['codigo' => 'CON-01', 'precio' => '350.00']);

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => 'CON-01',
                'nombre' => $servicio->nombre,
                'descripcion' => null,
                'categoria_id' => $servicio->categoria_id,
                'duracion_minutos' => 30,
                'precio' => '400',
                'activo' => '1',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('portal.servicios.index'));

        expect($servicio->fresh()->precio)->toBe('400.00')
            ->and(Auditoria::query()->where('accion', 'servicio_actualizado')->sole()->datos_nuevos)->toBe(['campos' => ['precio']]);
    });

    it('no altera los precios, duraciones ni el fin de las citas existentes', function (): void {
        $servicio = ServicioFactory::new()->create(['precio' => '350.00', 'duracion_minutos' => 30]);
        $cita = CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-11-20 10:00:00'))
            ->conServicio($servicio)
            ->create();

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => $servicio->codigo,
                'categoria_id' => $servicio->categoria_id,
                'duracion_minutos' => 90,
                'precio' => '999.99',
            ]))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('cita_servicios', [
            'cita_id' => $cita->id,
            'servicio_id' => $servicio->id,
            'precio' => '350.00',
            'duracion_minutos' => 30,
        ]);
        expect($cita->fresh()->fin->toDateTimeString())->toBe('2026-11-20 10:30:00')
            ->and($servicio->fresh()->only(['duracion_minutos', 'precio']))->toBe(['duracion_minutos' => 90, 'precio' => '999.99']);
    });

    it('conserva la categoría actual aunque esté inactiva', function (): void {
        $categoria = servicioGestionCategoria('Estética');
        $servicio = ServicioFactory::new()->create(['categoria_id' => $categoria->id]);
        $categoria->update(['activo' => false]);

        $this->actingAs(servicioGestionAdministrador())
            ->get(route('portal.servicios.edit', $servicio))
            ->assertOk()
            ->assertSee('Estética (inactiva)');

        $this->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
            'codigo' => $servicio->codigo,
            'categoria_id' => $categoria->id,
        ]))->assertSessionHasNoErrors();

        expect($servicio->fresh()->categoria_id)->toBe($categoria->id);
    });

    it('rechaza cambiar a otra categoría inactiva', function (): void {
        $servicio = ServicioFactory::new()->create();
        $inactiva = servicioGestionCategoria('Estética', false);

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => $servicio->codigo,
                'categoria_id' => $inactiva->id,
            ]))
            ->assertSessionHasErrors('categoria_id');

        expect($servicio->fresh()->categoria_id)->not->toBe($inactiva->id);
    });

    it('admite el código propio al editar', function (): void {
        $servicio = ServicioFactory::new()->create(['codigo' => 'CON-01']);

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => 'con-01',
                'categoria_id' => $servicio->categoria_id,
            ]))
            ->assertSessionHasNoErrors();
    });
});

describe('servicio desactivado', function (): void {
    it('deja de ofrecerse en el formulario de nueva cita', function (): void {
        $activo = ServicioFactory::new()->create(['nombre' => 'Consulta general']);
        $inactivo = ServicioFactory::new()->create(['nombre' => 'Consulta retirada']);

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $inactivo), servicioGestionDatos([
                'codigo' => $inactivo->codigo,
                'nombre' => $inactivo->nombre,
                'categoria_id' => $inactivo->categoria_id,
                'activo' => '0',
            ]))
            ->assertSessionHasNoErrors();

        expect($inactivo->fresh()->activo)->toBeFalse();

        // Sin el aviso «Servicio Consulta retirada actualizado.», que nombra el servicio.
        session()->forget('success');

        $this->get(route('portal.citas.create'))
            ->assertOk()
            ->assertSee($activo->nombre)
            ->assertDontSee('Consulta retirada');
    });

    it('lo rechazan el registro de la cita y la consulta de horarios', function (): void {
        $servicio = ServicioFactory::new()->inactivo()->create();
        $propietario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conPropietario($propietario)->create();
        $profesional = ProfesionalFactory::new()->create();
        $recepcionista = UserFactory::new()->recepcionista()->create();

        $this->actingAs($recepcionista)
            ->post(route('portal.citas.store'), [
                'propietario_id' => $propietario->id,
                'mascota_id' => $mascota->id,
                'profesional_id' => $profesional->id,
                'servicios' => [$servicio->id],
                'inicio' => '2026-12-01T10:00',
            ])
            ->assertSessionHasErrors('servicios.0');

        $this->getJson(route('portal.citas.horarios-disponibles', [
            'profesional_id' => $profesional->id,
            'fecha' => '2026-12-01',
            'servicios' => [$servicio->id],
        ]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['servicios.0' => 'Uno o más servicios no existen o están inactivos.']);

        $this->assertDatabaseCount('citas', 0);
    });

    it('lo rechaza el registro de la cita aunque se desactive después de validar', function (): void {
        $servicio = ServicioFactory::new()->inactivo()->create();
        $propietario = PropietarioFactory::new()->create();
        $mascota = MascotaFactory::new()->conPropietario($propietario)->create();

        expect(fn () => app(RegistroCitaService::class)->registrar([
            'propietario_modo' => 'existente',
            'propietario_id' => $propietario->id,
            'mascota_modo' => 'existente',
            'mascota_id' => $mascota->id,
            'profesional_id' => ProfesionalFactory::new()->create()->id,
            'servicios' => [$servicio->id],
            'inicio' => CarbonImmutable::parse('2026-12-01 10:00:00'),
            'urgente' => false,
            'motivo' => null,
            'observaciones' => null,
        ], UserFactory::new()->recepcionista()->create()->id))->toThrow(ValidationException::class, 'Uno o más servicios ya no están disponibles.');

        $this->assertDatabaseCount('citas', 0);
    });

    it('se sigue mostrando en las citas antiguas', function (): void {
        $servicio = ServicioFactory::new()->create(['nombre' => 'Consulta histórica']);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-11-20 10:00:00'))
            ->conServicio($servicio)
            ->create();
        $servicio->update(['activo' => false]);

        $this->actingAs(servicioGestionAdministrador())
            ->get(route('portal.citas.index', ['fecha' => '2026-11-20']))
            ->assertOk()
            ->assertSee('Consulta histórica');
    });
});

describe('clasificación quirúrgica', function (): void {
    it('rechaza cambiarla si el servicio tiene citas no canceladas que aún no terminan', function (bool $haciaQuirurgica): void {
        $consultas = servicioGestionCategoria('Consultas');
        $cirugia = servicioGestionCategoria('Cirugía');
        $servicio = ServicioFactory::new()->create(['categoria_id' => $haciaQuirurgica ? $consultas->id : $cirugia->id]);
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-01 10:00:00'))
            ->conServicio($servicio)
            ->create();
        $destino = $haciaQuirurgica ? $cirugia : $consultas;

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => $servicio->codigo,
                'categoria_id' => $destino->id,
            ]))
            ->assertSessionHasErrors(['categoria_id' => ServicioService::MENSAJE_CAMBIO_QUIRURGICO]);

        expect($servicio->fresh()->categoria_id)->not->toBe($destino->id)
            ->and(Auditoria::query()->where('accion', 'servicio_actualizado')->exists())->toBeFalse();
    })->with(['hacia quirúrgica' => true, 'desde quirúrgica' => false]);

    it('permite cambiarla si las citas del servicio ya terminaron o están canceladas', function (string $caso): void {
        $servicio = ServicioFactory::new()->categoria('Consultas')->create();
        $cirugia = servicioGestionCategoria('Cirugía');
        $cita = CitaFactory::new()->conServicio($servicio);
        $caso === 'pasada'
            ? $cita->programadaPara(CarbonImmutable::parse('2026-11-20 10:00:00'))->create()
            : $cita->cancelada()->programadaPara(CarbonImmutable::parse('2026-12-01 10:00:00'))->create();

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => $servicio->codigo,
                'categoria_id' => $cirugia->id,
            ]))
            ->assertSessionHasNoErrors();

        expect($servicio->fresh()->categoria_id)->toBe($cirugia->id);
    })->with(['pasada', 'cancelada']);

    it('permite cambiar de categoría con citas próximas si la clasificación no cambia', function (): void {
        $servicio = ServicioFactory::new()->categoria('Consultas')->create();
        $estetica = servicioGestionCategoria('Estética');
        CitaFactory::new()
            ->programadaPara(CarbonImmutable::parse('2026-12-01 10:00:00'))
            ->conServicio($servicio)
            ->create();

        $this->actingAs(servicioGestionAdministrador())
            ->put(route('portal.servicios.update', $servicio), servicioGestionDatos([
                'codigo' => $servicio->codigo,
                'categoria_id' => $estetica->id,
            ]))
            ->assertSessionHasNoErrors();

        expect($servicio->fresh()->categoria_id)->toBe($estetica->id);
    });

    it('marca las categorías quirúrgicas en el selector', function (): void {
        servicioGestionCategoria('Cirugía');
        servicioGestionCategoria('Consultas');

        $this->actingAs(servicioGestionAdministrador())
            ->get(route('portal.servicios.create'))
            ->assertOk()
            ->assertSee('Cirugía (Quirúrgica: se programa en quirófano, no en la agenda)')
            ->assertDontSee('Consultas (Quirúrgica');
    });
});

describe('listado', function (): void {
    it('muestra categoría, estado y número de citas sin cargas diferidas', function (): void {
        $usado = ServicioFactory::new()->create(['nombre' => 'Alfa consulta']);
        ServicioFactory::new()->inactivo()->sinCategoria()->create(['nombre' => 'Beta retirado']);
        CitaFactory::new()->count(2)->conServicio($usado)->create();

        $this->actingAs(servicioGestionAdministrador())
            ->get(route('portal.servicios.index'))
            ->assertOk()
            ->assertSeeInOrder(['Alfa consulta', 'Consultas', 'Usado en 2 citas · Activo', 'Beta retirado', 'Sin categoría', 'Usado en 0 citas · Inactivo']);
    });

    it('filtra por texto literal, categoría y estado', function (array $filtros, array $esperados): void {
        $consultas = servicioGestionCategoria('Consultas');
        $estetica = servicioGestionCategoria('Estética');
        ServicioFactory::new()->create(['codigo' => 'CON-100%', 'nombre' => 'Consulta', 'categoria_id' => $consultas->id]);
        ServicioFactory::new()->create(['codigo' => 'EST_01', 'nombre' => 'Corte', 'categoria_id' => $estetica->id]);
        ServicioFactory::new()->inactivo()->create(['codigo' => 'EST-02', 'nombre' => 'Baño', 'categoria_id' => $estetica->id]);

        if (isset($filtros['categoria'])) {
            $filtros['categoria_id'] = CategoriaServicio::query()->where('nombre', $filtros['categoria'])->value('id');
            unset($filtros['categoria']);
        }

        $this->actingAs(servicioGestionAdministrador())
            ->get(route('portal.servicios.index', $filtros))
            ->assertOk()
            ->assertViewHas('servicios', fn (LengthAwarePaginator $paginador): bool => $paginador->getCollection()->pluck('nombre')->all() === $esperados);
    })->with([
        'porcentaje literal' => [['buscar' => '%'], ['Consulta']],
        'guion bajo literal' => [['buscar' => '_'], ['Corte']],
        'por nombre' => [['buscar' => 'cort'], ['Corte']],
        'por categoría' => [['categoria' => 'Estética'], ['Baño', 'Corte']],
        'solo activos' => [['estado' => 'activos'], ['Consulta', 'Corte']],
        'solo inactivos' => [['estado' => 'inactivos'], ['Baño']],
        'todos' => [['estado' => 'todos'], ['Baño', 'Consulta', 'Corte']],
    ]);
});
