<?php

/**
 * Listado y búsqueda de expedientes clínicos (`portal.atenciones.expedientes`).
 *
 * - El veterinario con profesional activo solo ve sus propias atenciones (misma
 *   regla que `AtencionController::show()`), ordenadas por `fecha_atencion` desc.
 * - Filtros: `mascota` (nombre o código), `propietario` (nombre o apellido),
 *   rango `desde`/`hasta` por días completos y `estado`. Los textos son literales.
 * - La paginación conserva los filtros y las consultas no crecen con N atenciones.
 */

use App\Models\Atencion;
use App\Models\Profesional;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\MascotaFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\PropietarioFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
    $this->profesional = ProfesionalFactory::new()->veterinario()->create();
});

/**
 * Crea una atención del profesional para una mascota y un propietario con los
 * atributos indicados.
 *
 * @param  array<string, mixed>  $mascota
 * @param  array<string, mixed>  $propietario
 * @param  array<string, mixed>  $atencion
 */
function expedienteDe(
    Profesional $profesional,
    array $mascota = [],
    array $propietario = [],
    array $atencion = [],
    ?AtencionFactory $factory = null,
): Atencion {
    $duenio = PropietarioFactory::new()->create($propietario + ['nombre' => 'Ana', 'apellido' => 'Pérez']);
    $paciente = MascotaFactory::new()->conPropietario($duenio)->create($mascota + ['nombre' => 'Toby']);
    $cita = CitaFactory::new()->completada()->create([
        'mascota_id' => $paciente->id,
        'profesional_id' => $profesional->id,
    ]);

    return ($factory ?? AtencionFactory::new())->create(['cita_id' => $cita->id] + $atencion);
}

/**
 * Consulta el listado como el veterinario del profesional.
 *
 * @param  array<string, mixed>  $filtros
 */
function expedientesListar(TestCase $test, Profesional $profesional, array $filtros = []): TestResponse
{
    return $test->actingAs($profesional->user)->get(route('portal.atenciones.expedientes', $filtros));
}

/**
 * Identificadores de las atenciones de la página actual, en su orden.
 *
 * @return list<int>
 */
function expedientesIds(TestResponse $response): array
{
    return $response->viewData('atenciones')->getCollection()->pluck('id')->all();
}

describe('alcance y orden', function (): void {
    it('muestra solo las atenciones propias ordenadas por fecha de atención descendente', function (): void {
        $antigua = expedienteDe($this->profesional, atencion: ['fecha_atencion' => now()->subDays(3)]);
        $reciente = expedienteDe($this->profesional, atencion: ['fecha_atencion' => now()->subHour()]);
        $ajena = expedienteDe(ProfesionalFactory::new()->veterinario()->create());

        $response = expedientesListar($this, $this->profesional)->assertOk();

        expect(expedientesIds($response))->toBe([$reciente->id, $antigua->id])
            ->not->toContain($ajena->id);
        $response->assertSee(route('portal.atenciones.show', $reciente))
            ->assertDontSee(route('portal.atenciones.show', $ajena));
    });

    it('muestra la fecha, los folios, la mascota, el propietario y el estado de cada expediente', function (): void {
        $atencion = expedienteDe(
            $this->profesional,
            ['nombre' => 'Firulais', 'codigo' => 'M-FIRU-01'],
            ['nombre' => 'Lucía', 'apellido' => 'Gómez'],
            ['fecha_atencion' => CarbonImmutable::parse('2026-11-30 16:45:00')],
            AtencionFactory::new()->cerrada(),
        );

        expedientesListar($this, $this->profesional)
            ->assertOk()
            ->assertSeeInOrder([
                $atencion->folio,
                $atencion->cita->folio,
                'Firulais',
                'M-FIRU-01',
                'Lucía Gómez',
                '30/11/2026 16:45',
                'Cerrada',
            ]);
    });

    it('muestra el estado vacío cuando el veterinario no tiene expedientes', function (): void {
        expedienteDe(ProfesionalFactory::new()->veterinario()->create());

        expedientesListar($this, $this->profesional)
            ->assertOk()
            ->assertSee('Aún no tienes expedientes');
    });

    it('rechaza con 403 al veterinario con profesional inactivo', function (): void {
        expedienteDe($this->profesional);
        $this->profesional->update(['estado' => 'inactivo']);

        $this->actingAs($this->profesional->user()->firstOrFail())
            ->get(route('portal.atenciones.expedientes'))
            ->assertForbidden();
    });
});

describe('filtros', function (): void {
    it('filtra por nombre o código de la mascota', function (string $termino): void {
        $buscada = expedienteDe($this->profesional, ['nombre' => 'Firulais', 'codigo' => 'M-BUSCADA']);
        expedienteDe($this->profesional, ['nombre' => 'Toby', 'codigo' => 'M-OTRA']);

        expect(expedientesIds(expedientesListar($this, $this->profesional, ['mascota' => $termino])))
            ->toBe([$buscada->id]);
    })->with(['nombre parcial' => 'rulai', 'código parcial' => 'buscada']);

    it('filtra por nombre o apellido del propietario', function (string $termino): void {
        $buscada = expedienteDe($this->profesional, propietario: ['nombre' => 'Lucía', 'apellido' => 'Gómez']);
        expedienteDe($this->profesional, propietario: ['nombre' => 'Ana', 'apellido' => 'Pérez']);

        expect(expedientesIds(expedientesListar($this, $this->profesional, ['propietario' => $termino])))
            ->toBe([$buscada->id]);
    })->with(['nombre' => 'Lucía', 'apellido' => 'gómez']);

    it('filtra por rango de fechas incluyendo los días límite completos', function (): void {
        $antesDelRango = expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-09 23:59:59']);
        $inicio = expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-10 00:00:00']);
        $fin = expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-20 23:59:59']);
        $despuesDelRango = expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-21 00:00:00']);

        $ids = expedientesIds(expedientesListar($this, $this->profesional, ['desde' => '2026-11-10', 'hasta' => '2026-11-20']));

        expect($ids)->toBe([$fin->id, $inicio->id])
            ->not->toContain($antesDelRango->id)
            ->not->toContain($despuesDelRango->id);
    });

    it('acepta un rango de un solo día', function (): void {
        $delDia = expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-15 12:00:00']);
        expedienteDe($this->profesional, atencion: ['fecha_atencion' => '2026-11-16 00:00:00']);

        expect(expedientesIds(expedientesListar($this, $this->profesional, ['desde' => '2026-11-15', 'hasta' => '2026-11-15'])))
            ->toBe([$delDia->id]);
    });

    it('filtra por estado de la atención', function (string $estado, string $esperada): void {
        $atenciones = [
            'abierta' => expedienteDe($this->profesional),
            'cerrada' => expedienteDe($this->profesional, factory: AtencionFactory::new()->cerrada()),
        ];

        expect(expedientesIds(expedientesListar($this, $this->profesional, ['estado' => $estado])))
            ->toBe([$atenciones[$esperada]->id]);
    })->with([
        'abiertas' => ['abierta', 'abierta'],
        'cerradas' => ['cerrada', 'cerrada'],
    ]);

    it('trata % y _ como texto literal en las búsquedas', function (string $filtro, array $atributos, string $termino): void {
        $literal = $filtro === 'mascota'
            ? expedienteDe($this->profesional, $atributos)
            : expedienteDe($this->profesional, propietario: $atributos);
        expedienteDe($this->profesional, ['nombre' => 'Rocky', 'codigo' => 'M-ROCKY'], ['nombre' => 'Mario', 'apellido' => 'Ruiz']);

        expect(expedientesIds(expedientesListar($this, $this->profesional, [$filtro => $termino])))
            ->toBe([$literal->id]);
    })->with([
        'porcentaje en mascota' => ['mascota', ['nombre' => 'Max 100%'], '%'],
        'guion bajo en mascota' => ['mascota', ['codigo' => 'M_ESPECIAL'], '_'],
        'porcentaje en propietario' => ['propietario', ['apellido' => 'Cien%'], '%'],
        'guion bajo en propietario' => ['propietario', ['nombre' => 'Jo_se'], '_'],
    ]);

    it('rechaza una fecha final anterior a la inicial', function (): void {
        $this->actingAs($this->profesional->user)
            ->from(route('portal.atenciones.expedientes'))
            ->get(route('portal.atenciones.expedientes', ['desde' => '2026-11-20', 'hasta' => '2026-11-19']))
            ->assertRedirect(route('portal.atenciones.expedientes'))
            ->assertSessionHasErrors(['hasta' => 'La fecha final no puede ser anterior a la fecha inicial.']);
    });

    it('rechaza fechas con formato distinto de AAAA-MM-DD y estados desconocidos', function (array $filtros, string $campo): void {
        $this->actingAs($this->profesional->user)
            ->get(route('portal.atenciones.expedientes', $filtros))
            ->assertSessionHasErrors([$campo]);
    })->with([
        'desde con barra' => [['desde' => '20/11/2026'], 'desde'],
        'hasta con hora' => [['hasta' => '2026-11-20 10:00'], 'hasta'],
        'estado desconocido' => [['estado' => 'eliminada'], 'estado'],
    ]);

    it('muestra el estado sin resultados cuando ningún expediente coincide', function (): void {
        expedienteDe($this->profesional, ['nombre' => 'Toby']);

        expedientesListar($this, $this->profesional, ['mascota' => 'Inexistente'])
            ->assertOk()
            ->assertSee('No encontramos expedientes');
    });
});

describe('paginación y rendimiento', function (): void {
    it('pagina de 15 en 15 y conserva los filtros en los enlaces', function (): void {
        foreach (range(1, 16) as $dia) {
            expedienteDe($this->profesional, ['nombre' => 'Luna'], atencion: ['fecha_atencion' => now()->subDays($dia)]);
        }
        expedienteDe($this->profesional, ['nombre' => 'Toby']);

        $response = expedientesListar($this, $this->profesional, ['mascota' => 'Luna', 'estado' => 'abierta']);
        $paginador = $response->viewData('atenciones');

        expect($paginador->total())->toBe(16)
            ->and($paginador->count())->toBe(15)
            ->and($paginador->nextPageUrl())->toContain('mascota=Luna')->toContain('estado=abierta');
        $response->assertSee($paginador->nextPageUrl());

        expect(expedientesIds(expedientesListar($this, $this->profesional, ['mascota' => 'Luna', 'estado' => 'abierta', 'page' => 2])))
            ->toHaveCount(1);
    });

    it('ejecuta las mismas consultas con una o varias atenciones', function (): void {
        $contarConsultas = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            expedientesListar($this, $this->profesional)->assertOk();
            $total = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $total;
        };

        expedienteDe($this->profesional);
        $contarConsultas();
        $conUna = $contarConsultas();

        foreach (range(1, 5) as $indice) {
            expedienteDe($this->profesional, ['nombre' => "Mascota {$indice}"], factory: $indice % 2 === 0 ? AtencionFactory::new()->cerrada() : null);
        }

        expect($contarConsultas())->toBe($conUna);
    });
});

describe('vistas', function (): void {
    it('escapa los nombres de mascota y propietario', function (): void {
        expedienteDe(
            $this->profesional,
            ['nombre' => '<script>alert("m")</script>'],
            ['nombre' => '<b>Dueño</b>'],
        );

        expedientesListar($this, $this->profesional)
            ->assertOk()
            ->assertSee('&lt;script&gt;alert(&quot;m&quot;)&lt;/script&gt;', false)
            ->assertDontSee('<script>alert("m")</script>', false)
            ->assertSee('&lt;b&gt;Dueño&lt;/b&gt;', false)
            ->assertDontSee('<b>Dueño</b>', false);
    });

    it('marca como activa solo la entrada «Expedientes» en el listado y en el expediente', function (string $pagina): void {
        $atencion = expedienteDe($this->profesional);
        $url = $pagina === 'listado'
            ? route('portal.atenciones.expedientes')
            : route('portal.atenciones.show', $atencion);

        $documento = new DOMDocument;
        libxml_use_internal_errors(true);
        $documento->loadHTML('<?xml encoding="UTF-8">'.$this->actingAs($this->profesional->user)->get($url)->assertOk()->getContent());
        libxml_clear_errors();
        $activos = collect(iterator_to_array((new DOMXPath($documento))->query('//a[@aria-current="page"]')))
            ->map(fn (DOMElement $enlace): string => $enlace->getAttribute('href'))
            ->unique()
            ->values()
            ->all();

        expect($activos)->toBe([route('portal.atenciones.expedientes')]);
    })->with(['listado', 'expediente']);

    it('enlaza el listado desde la atención clínica y las migas del expediente', function (): void {
        $atencion = expedienteDe($this->profesional);
        $enlace = 'href="'.route('portal.atenciones.expedientes').'"';

        $this->actingAs($this->profesional->user)
            ->get(route('portal.atenciones.index'))
            ->assertOk()
            ->assertSee('Ver expedientes')
            ->assertSee($enlace, false);

        $this->get(route('portal.atenciones.show', $atencion))
            ->assertOk()
            ->assertSeeInOrder(['Ruta de navegación', $enlace, $atencion->folio], false);
    });
});
