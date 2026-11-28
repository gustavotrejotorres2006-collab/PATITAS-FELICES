<?php

/**
 * Regresión de U4 en `HospitalizacionController::index`: una sola consulta de
 * atenciones abiertas con `withExists` alimenta las dos listas.
 *
 * - `admissionAttentions`: `hospitalizacion_recomendada` y sin hospitalización internada.
 * - `surgeryAttentions`: sin cirugía en estado `programada`.
 * - Ambas exigen atención abierta, con propietario y con nota clínica, se ordenan por
 *   `fecha_atencion` desc y el veterinario solo ve sus propias atenciones.
 * - `productos` solo se consulta en la pestaña de cirugías y si alguna
 *   cirugía programada cumple `now() + 1 min >= programada_at`.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\Profesional;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\LoteInventarioFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
});

/**
 * Atención abierta con nota clínica del profesional indicado.
 *
 * @param  array<string, mixed>  $atributos
 */
function listadosAtencion(?Profesional $profesional = null, bool $recomendada = true, array $atributos = []): Atencion
{
    $cita = CitaFactory::new()->completada()->create(
        $profesional ? ['profesional_id' => $profesional->id] : [],
    );
    $factory = AtencionFactory::new()->conNotaClinica();

    return ($recomendada ? $factory->hospitalizacionRecomendada() : $factory)
        ->create(['cita_id' => $cita->id] + $atributos);
}

/**
 * Registra una hospitalización de la atención en el estado indicado.
 */
function listadosHospitalizar(Atencion $atencion, string $estado): Hospitalizacion
{
    return Hospitalizacion::query()->create([
        'folio' => 'HOS-LISTADO-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subDay(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => $estado,
        'alta_at' => $estado === 'alta' ? now()->subHour() : null,
    ]);
}

/**
 * Registra una cirugía de la atención en el estado y la hora indicados.
 */
function listadosCirugia(Atencion $atencion, string $estado = 'programada', ?CarbonImmutable $programadaAt = null): Cirugia
{
    return Cirugia::query()->create([
        'folio' => 'CIR-LISTADO-'.$atencion->id.'-'.$estado,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => $programadaAt ?? now()->addDays(2),
        'duracion_minutos' => 60,
        'estado' => $estado,
        'consentimiento_firmado_at' => now()->subDay(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

/**
 * IDs de una colección de atenciones, en su orden.
 *
 * @param  Collection<int, Atencion>  $atenciones
 * @return list<int>
 */
function listadosIds(Collection $atenciones): array
{
    return $atenciones->pluck('id')->all();
}

/**
 * Consulta el índice como el usuario indicado, en la pestaña indicada (o la
 * predeterminada), y devuelve la respuesta.
 */
function listadosIndice(TestCase $test, User $usuario, ?string $pestana = null): TestResponse
{
    $parametros = $pestana === null ? [] : ['pestana' => $pestana];

    return $test->actingAs($usuario)->get(route('portal.hospitalizaciones.index', $parametros))->assertOk();
}

describe('lista de admisión', function (): void {
    it('incluye la atención recomendada sin hospitalización', function (): void {
        $atencion = listadosAtencion();

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    });

    it('excluye la atención con hospitalización internada pero la ofrece para cirugía', function (): void {
        $atencion = listadosAtencion();
        listadosHospitalizar($atencion, 'internada');

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => $lista->isEmpty())
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    });

    it('vuelve a ofrecer la atención recomendada cuya hospitalización ya fue dada de alta', function (): void {
        $atencion = listadosAtencion();
        listadosHospitalizar($atencion, 'alta');

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    });

    it('excluye la atención sin recomendación de hospitalización', function (): void {
        $atencion = listadosAtencion(recomendada: false);

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => $lista->isEmpty())
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    });
});

describe('lista de cirugía', function (): void {
    it('excluye la atención con una cirugía programada pero la mantiene en admisión', function (): void {
        $atencion = listadosAtencion();
        listadosCirugia($atencion);

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => $lista->isEmpty())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    });

    it('ofrece la atención cuya única cirugía ya no está programada', function (string $estado): void {
        $atencion = listadosAtencion();
        listadosCirugia($atencion, $estado, now()->subDay()->toImmutable());

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$atencion->id]);
    })->with(['completada', 'cancelada']);
});

describe('filtros comunes y orden', function (): void {
    it('excluye de ambas listas las atenciones cerradas, sin propietario o sin nota clínica', function (): void {
        listadosAtencion(atributos: ['estado' => 'cerrada']);
        listadosAtencion(atributos: ['propietario_id' => null]);
        AtencionFactory::new()->hospitalizacionRecomendada()->create();

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => $lista->isEmpty())
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => $lista->isEmpty());
    });

    it('ordena ambas listas por fecha de atención descendente', function (): void {
        $antigua = listadosAtencion(atributos: ['fecha_atencion' => now()->subDays(3)]);
        $reciente = listadosAtencion(atributos: ['fecha_atencion' => now()->subHour()]);
        $intermedia = listadosAtencion(atributos: ['fecha_atencion' => now()->subDay()]);
        $esperado = [$reciente->id, $intermedia->id, $antigua->id];

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === $esperado)
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === $esperado);
    });

    it('muestra al veterinario solo sus atenciones y al administrador todas', function (): void {
        $veterinario = ProfesionalFactory::new()->veterinario()->create();
        $propia = listadosAtencion($veterinario, atributos: ['fecha_atencion' => now()->subHours(2)]);
        $ajena = listadosAtencion(atributos: ['fecha_atencion' => now()->subHour()]);

        listadosIndice($this, $veterinario->user)
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$propia->id])
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$propia->id]);

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertViewHas('admissionAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$ajena->id, $propia->id])
            ->assertViewHas('surgeryAttentions', fn (Collection $lista): bool => listadosIds($lista) === [$ajena->id, $propia->id]);
    });

    it('muestra en los selects la mascota y el propietario de cada atención', function (): void {
        $atencion = listadosAtencion();

        listadosIndice($this, UserFactory::new()->administrador()->create())
            ->assertSee($atencion->mascota->nombre.' · '.$atencion->propietario->nombre.' · '.$atencion->folio);
    });
});

describe('catálogo de insumos', function (): void {
    it('no consulta productos si ninguna cirugía alcanza su hora', function (int $minutosHastaCirugia): void {
        $atencion = listadosAtencion();
        listadosCirugia($atencion, programadaAt: now()->addMinutes($minutosHastaCirugia)->toImmutable());
        ProductoFactory::new()->conStock(10)->create();
        $administrador = UserFactory::new()->administrador()->create();

        DB::enableQueryLog();
        listadosIndice($this, $administrador, 'cirugias')
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->isEmpty())
            ->assertDontSee('Cerrar cirugía y registrar insumos');
        $consultasDeProductos = collect(DB::getQueryLog())
            ->filter(fn (array $consulta): bool => str_contains($consulta['query'], 'from "productos"'));

        expect($consultasDeProductos)->toBeEmpty();
    })->with([
        'dentro de dos minutos' => [2],
        'dentro de un día' => [60 * 24],
    ]);

    it('no consulta productos sin cirugías programadas', function (): void {
        listadosCirugia(listadosAtencion(), 'completada', now()->subHour()->toImmutable());
        $administrador = UserFactory::new()->administrador()->create();

        DB::enableQueryLog();
        listadosIndice($this, $administrador, 'cirugias')
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->isEmpty());

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from "productos"')))
            ->toBeEmpty();
    });

    it('carga el catálogo cuando la cirugía alcanza su hora en menos de un minuto', function (): void {
        listadosCirugia(listadosAtencion(), programadaAt: now()->addMinute()->toImmutable());
        $producto = ProductoFactory::new()->conStock(10)->create();

        listadosIndice($this, UserFactory::new()->administrador()->create(), 'cirugias')
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->pluck('id')->all() === [$producto->id])
            ->assertDontSee('Cerrar cirugía y registrar insumos');
    });

    it('ofrece en el cierre de una cirugía vencida solo productos activos con lote vigente', function (): void {
        listadosCirugia(listadosAtencion(), programadaAt: now()->subHour()->toImmutable());
        $vigente = ProductoFactory::new()->create(['nombre' => 'Sutura absorbible', 'unidad_base' => 'pieza']);
        LoteInventarioFactory::new()->caducaEn(0)->create(['producto_id' => $vigente->id]);
        $vencido = ProductoFactory::new()->create(['nombre' => 'Gasa vencida']);
        LoteInventarioFactory::new()->vencido()->create(['producto_id' => $vencido->id]);
        $agotado = ProductoFactory::new()->create(['nombre' => 'Jeringa agotada']);
        LoteInventarioFactory::new()->agotado()->create(['producto_id' => $agotado->id]);
        $inactivo = ProductoFactory::new()->inactivo()->create(['nombre' => 'Catéter inactivo']);
        LoteInventarioFactory::new()->create(['producto_id' => $inactivo->id]);
        ProductoFactory::new()->create(['nombre' => 'Guantes sin lote']);
        $administrador = UserFactory::new()->administrador()->create();

        DB::enableQueryLog();
        listadosIndice($this, $administrador, 'cirugias')
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->pluck('id')->all() === [$vigente->id])
            ->assertSee('Cerrar cirugía y registrar insumos')
            ->assertSee('<option value="'.$vigente->id.'">Sutura absorbible (pieza)</option>', false)
            ->assertDontSee('Gasa vencida')
            ->assertDontSee('Jeringa agotada')
            ->assertDontSee('Catéter inactivo')
            ->assertDontSee('Guantes sin lote');

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from "productos"')))
            ->toHaveCount(1);
    });

    it('carga el catálogo para el veterinario cuando su cirugía ya está vencida', function (): void {
        $veterinario = ProfesionalFactory::new()->veterinario()->create();
        listadosCirugia(listadosAtencion($veterinario), programadaAt: now()->subMinutes(5)->toImmutable());
        $producto = ProductoFactory::new()->conStock(5)->create();

        listadosIndice($this, $veterinario->user, 'cirugias')
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->pluck('id')->all() === [$producto->id])
            ->assertSee('Cerrar cirugía y registrar insumos');
    });

    it('no consulta productos para el veterinario si la única cirugía vencida es ajena', function (): void {
        $veterinario = ProfesionalFactory::new()->veterinario()->create();
        listadosCirugia(listadosAtencion(), programadaAt: now()->subHour()->toImmutable());
        ProductoFactory::new()->conStock(5)->create();

        listadosIndice($this, $veterinario->user, 'cirugias')
            ->assertViewHas('cirugias', fn (Collection $cirugias): bool => $cirugias->isEmpty())
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->isEmpty());
    });
});
