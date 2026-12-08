<?php

/**
 * Pestañas del tablero hospitalario (requerimiento 10,
 * `HospitalizacionController`).
 *
 * - `index` acepta `pestana` solo de la lista blanca; cualquier otro valor
 *   muestra la pestaña predeterminada (`hospitalizacion`) sin error.
 * - Cada formulario devuelve sus errores de validación en su propia bolsa y
 *   vuelve a la pestaña donde está; los rechazos de `HospitalizacionService`
 *   quedan en la bolsa `default`, también en su pestaña.
 * - La reprogramación conserva la bolsa `default` y vuelve a su formulario.
 *
 * Las redirecciones de éxito de cada acción se cubren en las pruebas de cada
 * flujo (`HospitalizacionManagementTest`, `Quirofano/*`, `Seguridad/*`).
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use App\Models\Hospitalizacion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CirugiaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
});

/**
 * URL del tablero en la pestaña indicada.
 */
function pestanasUrl(string $pestana): string
{
    return route('portal.hospitalizaciones.index', ['pestana' => $pestana]);
}

/**
 * Hospitalización internada de una atención recomendada, con su veterinario.
 *
 * @return array{0: Hospitalizacion, 1: User}
 */
function pestanasHospitalizacion(): array
{
    $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();
    $hospitalizacion = Hospitalizacion::query()->create([
        'folio' => 'HOS-PESTANAS-'.$atencion->id,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create()->id,
        'ingresada_at' => now()->subHour(),
        'ingresada_por' => $atencion->creado_por,
        'estado' => 'internada',
    ]);

    return [$hospitalizacion, $atencion->profesional->user];
}

/**
 * Veterinario responsable de la atención de la cirugía.
 */
function pestanasResponsable(Cirugia|Atencion $registro): User
{
    $atencion = $registro instanceof Cirugia ? $registro->atencion : $registro;

    return $atencion->profesional->user;
}

describe('pestaña solicitada', function (): void {
    it('muestra la pestaña indicada si está en la lista blanca', function (string $pestana): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(pestanasUrl($pestana))
            ->assertOk()
            ->assertViewHas('pestana', $pestana);
    })->with(['cirugias', 'hospitalizacion', 'espacios']);

    it('usa la pestaña predeterminada si falta o no es válida', function (array $consulta): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->get(route('portal.hospitalizaciones.index', $consulta))
            ->assertOk()
            ->assertViewHas('pestana', 'hospitalizacion');
    })->with([
        'sin pestaña' => [[]],
        'desconocida' => [['pestana' => 'inventario']],
        'vacía' => [['pestana' => '']],
        'mayúsculas' => [['pestana' => 'CIRUGIAS']],
        'arreglo' => [['pestana' => ['cirugias']]],
    ]);

    it('solo consulta el catálogo de insumos en la pestaña de cirugías', function (): void {
        CirugiaFactory::new()->create(['programada_at' => now()->subHour()]);
        $producto = ProductoFactory::new()->conStock(10)->create();
        $administrador = UserFactory::new()->administrador()->create();

        DB::enableQueryLog();
        $this->actingAs($administrador)
            ->get(pestanasUrl('hospitalizacion'))
            ->assertOk()
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->isEmpty());

        expect(collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'from "productos"')))
            ->toBeEmpty();

        $this->get(pestanasUrl('cirugias'))
            ->assertOk()
            ->assertViewHas('productos', fn (Collection $productos): bool => $productos->pluck('id')->all() === [$producto->id]);
    });
});

describe('errores de validación', function (): void {
    it('devuelve los errores de programar cirugía en su bolsa y en la pestaña de cirugías', function (): void {
        $atencion = AtencionFactory::new()->conNotaClinica()->create();

        $this->actingAs(pestanasResponsable($atencion))
            ->from(pestanasUrl('hospitalizacion'))
            ->post(route('portal.cirugias.store'), ['atencion_id' => $atencion->id, 'formulario' => 'programar'])
            ->assertRedirect(pestanasUrl('cirugias'))
            ->assertSessionHasErrorsIn('programarCirugia', ['espacio_id', 'cirujano_id', 'programada_at'])
            ->assertSessionDoesntHaveErrors(['espacio_id', 'cirujano_id', 'programada_at']);

        $this->assertDatabaseCount('cirugias', 0);
    });

    it('devuelve los errores de cancelar cirugía en su bolsa y en la pestaña de cirugías', function (): void {
        $cirugia = CirugiaFactory::new()->create();

        $this->actingAs(pestanasResponsable($cirugia))
            ->from(pestanasUrl('hospitalizacion'))
            ->post(route('portal.cirugias.cancelar', $cirugia), ['motivo_cancelacion' => '', 'cirugia_cancelada' => $cirugia->id])
            ->assertRedirect(pestanasUrl('cirugias'))
            ->assertSessionHasErrorsIn('cancelarCirugia', ['motivo_cancelacion' => 'Indica el motivo de la cancelación de la cirugía.'])
            ->assertSessionDoesntHaveErrors('motivo_cancelacion');

        expect($cirugia->fresh()->estado)->toBe('programada');
    });

    it('devuelve los errores de completar cirugía en su bolsa y en la pestaña de cirugías', function (int|string $cantidad): void {
        $cirugia = CirugiaFactory::new()->create(['programada_at' => now()->subHour()]);
        $producto = ProductoFactory::new()->conStock(10)->create();

        $this->actingAs(pestanasResponsable($cirugia))
            ->from(pestanasUrl('hospitalizacion'))
            ->post(route('portal.cirugias.completar', $cirugia), [
                'insumos' => [['producto_id' => $producto->id, 'cantidad' => $cantidad]],
                'cirugia_completada' => $cirugia->id,
            ])
            ->assertRedirect(pestanasUrl('cirugias'))
            ->assertSessionHasErrorsIn('completarCirugia', 'insumos.0.cantidad')
            ->assertSessionHasInput('cirugia_completada', $cirugia->id)
            ->assertSessionDoesntHaveErrors('insumos.0.cantidad');

        expect($cirugia->fresh()->estado)->toBe('programada');
    })->with([
        'cantidad no positiva (regla del formulario)' => [0],
        'producto sin cantidad (comprobación manual)' => [''],
    ]);

    it('devuelve los errores del ingreso en su bolsa y en la pestaña de hospitalización', function (): void {
        $atencion = AtencionFactory::new()->hospitalizacionRecomendada()->conNotaClinica()->create();

        $this->actingAs(pestanasResponsable($atencion))
            ->from(pestanasUrl('cirugias'))
            ->post(route('portal.hospitalizaciones.store'), ['atencion_id' => $atencion->id, 'formulario' => 'ingreso'])
            ->assertRedirect(pestanasUrl('hospitalizacion'))
            ->assertSessionHasErrorsIn('ingreso', 'espacio_id')
            ->assertSessionDoesntHaveErrors('espacio_id');

        $this->assertDatabaseCount('hospitalizaciones', 0);
    });

    it('devuelve los errores del monitoreo en su bolsa y en la pestaña de hospitalización', function (): void {
        [$hospitalizacion, $veterinario] = pestanasHospitalizacion();

        $this->actingAs($veterinario)
            ->from(pestanasUrl('espacios'))
            ->post(route('portal.hospitalizaciones.monitoreos.store', $hospitalizacion), ['tratamiento' => 'Reposo.', 'hospitalizacion_monitoreada' => $hospitalizacion->id])
            ->assertRedirect(pestanasUrl('hospitalizacion'))
            ->assertSessionHasErrorsIn('monitoreo', ['temperatura_c', 'nota_progreso'])
            ->assertSessionHasInput('hospitalizacion_monitoreada', $hospitalizacion->id)
            ->assertSessionDoesntHaveErrors(['temperatura_c', 'nota_progreso']);

        $this->assertDatabaseCount('monitoreos_hospitalarios', 0);
    });

    it('devuelve los errores del nuevo espacio en su bolsa y en la pestaña de espacios', function (): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->from(pestanasUrl('cirugias'))
            ->post(route('portal.espacios.store'), ['nombre' => 'Sala nueva', 'tipo' => 'consultorio'])
            ->assertRedirect(pestanasUrl('espacios'))
            ->assertSessionHasErrorsIn('espacio', 'tipo')
            ->assertSessionDoesntHaveErrors('tipo');

        $this->assertDatabaseCount('espacios_clinicos', 0);
    });

    it('acepta el campo oculto formulario sin validarlo', function (): void {
        $this->actingAs(UserFactory::new()->administrador()->create())
            ->post(route('portal.espacios.store'), ['nombre' => 'Quirófano B', 'tipo' => 'quirofano', 'formulario' => 'espacio'])
            ->assertRedirect(pestanasUrl('espacios'))
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('espacios_clinicos', ['nombre' => 'Quirófano B']);
    });
});

describe('rechazos del servicio', function (): void {
    it('conserva la bolsa default y vuelve a la pestaña de la acción', function (): void {
        $espacio = EspacioClinicoFactory::new()->hospitalizacion()->create();

        $this->actingAs(UserFactory::new()->administrador()->create())
            ->from(pestanasUrl('hospitalizacion'))
            ->post(route('portal.espacios.desinfectar', $espacio))
            ->assertRedirect(pestanasUrl('espacios'))
            ->assertSessionHasErrors(['espacio' => 'Solo se puede desinfectar un espacio que esté pendiente de limpieza.']);
    });

    it('rechaza el alta sin monitoreo en la bolsa default y en la pestaña de hospitalización', function (): void {
        [$hospitalizacion, $veterinario] = pestanasHospitalizacion();

        $this->actingAs($veterinario)
            ->from(pestanasUrl('cirugias'))
            ->post(route('portal.hospitalizaciones.alta', $hospitalizacion))
            ->assertRedirect(pestanasUrl('hospitalizacion'))
            ->assertSessionHasErrors('nota_progreso');

        expect($hospitalizacion->fresh()->estado)->toBe('internada');
    });
});

describe('reprogramación', function (): void {
    it('vuelve al formulario de reprogramación con los errores en la bolsa default', function (): void {
        $cirugia = CirugiaFactory::new()->create(['programada_at' => now()->addDays(2)]);
        $formulario = route('portal.cirugias.reprogramar', $cirugia);

        $this->actingAs(pestanasResponsable($cirugia))
            ->from($formulario)
            ->post(route('portal.cirugias.reprogramar.update', $cirugia), [])
            ->assertRedirect($formulario)
            ->assertSessionHasErrors(['espacio_id', 'programada_at', 'consentimiento_firmado'])
            ->assertSessionDoesntHaveErrors('programada_at', errorBag: 'programarCirugia');
    });
});
