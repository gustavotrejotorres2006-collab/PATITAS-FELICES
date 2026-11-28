<?php

/**
 * Sección de espacios clínicos y cierre de cirugías en `portal/hospitalizaciones/index`.
 *
 * - Espacios agrupados en «Quirófanos» y «Hospitalización» con contadores por estado.
 * - «Registrar desinfección» solo en espacios en `limpieza`.
 * - «Agregar espacio» solo para Administrador, desplegado si hay errores de `nombre`/`tipo`.
 * - Las opciones de insumos se renderizan una vez, escapadas, y se repiten en los tres selects.
 */

use App\Models\Atencion;
use App\Models\Cirugia;
use Carbon\CarbonImmutable;
use Database\Factories\AtencionFactory;
use Database\Factories\CitaFactory;
use Database\Factories\EspacioClinicoFactory;
use Database\Factories\ProductoFactory;
use Database\Factories\ProfesionalFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-01 10:00:00'));
});

/**
 * Consulta XPath sobre el HTML de la respuesta.
 */
function espaciosAgrupadosXPath(TestResponse $response): DOMXPath
{
    $documento = new DOMDocument;
    libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    libxml_clear_errors();

    return new DOMXPath($documento);
}

/**
 * Textos normalizados de los nodos que cumplen la expresión XPath.
 *
 * @return list<string>
 */
function espaciosAgrupadosTextos(TestResponse $response, string $expresion): array
{
    return collect(iterator_to_array(espaciosAgrupadosXPath($response)->query($expresion)))
        ->map(fn (DOMNode $nodo): string => preg_replace('/\s+/u', ' ', trim($nodo->textContent)))
        ->values()
        ->all();
}

/**
 * Elemento `<details>` que contiene el formulario de alta de espacios, o null.
 */
function espaciosAgrupadosDetalles(TestResponse $response): ?DOMElement
{
    $detalles = espaciosAgrupadosXPath($response)
        ->query('//details[.//form[@action="'.route('portal.espacios.store').'"]]')
        ->item(0);

    return $detalles instanceof DOMElement ? $detalles : null;
}

/**
 * Cirugía programada cuya hora ya pasó, lista para cerrarse.
 */
function espaciosAgrupadosCirugiaVencida(string $sufijo): Cirugia
{
    $cita = CitaFactory::new()->completada()->create();
    /** @var Atencion $atencion */
    $atencion = AtencionFactory::new()->conNotaClinica()->create(['cita_id' => $cita->id]);

    return Cirugia::query()->create([
        'folio' => 'CIR-AGRUPADOS-'.$sufijo,
        'atencion_id' => $atencion->id,
        'espacio_id' => EspacioClinicoFactory::new()->quirofano()->ocupado()->create()->id,
        'cirujano_id' => $atencion->profesional_id,
        'anestesiologo_id' => ProfesionalFactory::new()->veterinario()->create()->id,
        'propietario_id' => $atencion->propietario_id,
        'programada_at' => now()->subHour(),
        'duracion_minutos' => 60,
        'estado' => 'programada',
        'consentimiento_firmado_at' => now()->subDay(),
        'consentimiento_verificado_por' => $atencion->creado_por,
    ]);
}

it('agrupa los espacios por tipo con contadores por estado y desinfección solo en limpieza', function (): void {
    $disponible = EspacioClinicoFactory::new()->quirofano()->create(['nombre' => 'Quirófano A']);
    $limpiezaA = EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create(['nombre' => 'Quirófano B']);
    $limpiezaB = EspacioClinicoFactory::new()->quirofano()->enLimpieza()->create(['nombre' => 'Quirófano C']);
    $cama = EspacioClinicoFactory::new()->hospitalizacion()->ocupado()->create(['nombre' => 'Cama 1']);
    EspacioClinicoFactory::new()->hospitalizacion()->inactivo()->create(['nombre' => 'Cama dada de baja']);

    $response = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))
        ->assertOk()
        ->assertDontSee('Cama dada de baja');

    expect(espaciosAgrupadosTextos($response, '//h3[@id="spaces-quirofano-heading"]'))->toBe(['Quirófanos (3 quirófanos)'])
        ->and(espaciosAgrupadosTextos($response, '//h3[@id="spaces-hospitalizacion-heading"]'))->toBe(['Hospitalización (1 espacio)'])
        ->and(espaciosAgrupadosTextos($response, '//ul[@aria-label="Resumen por estado de quirófanos"]/li'))->toBe(['1 disponible', '0 ocupados', '2 en limpieza'])
        ->and(espaciosAgrupadosTextos($response, '//ul[@aria-label="Resumen por estado de hospitalización"]/li'))->toBe(['0 disponibles', '1 ocupado', '0 en limpieza'])
        ->and(espaciosAgrupadosTextos($response, '//section[@aria-labelledby="spaces-quirofano-heading"]//li//p[1]'))->toBe(['Quirófano A', 'Quirófano B', 'Quirófano C'])
        ->and(espaciosAgrupadosTextos($response, '//section[@aria-labelledby="spaces-hospitalizacion-heading"]//li//p[1]'))->toBe(['Cama 1']);

    $response->assertSee('action="'.route('portal.espacios.desinfectar', $limpiezaA).'"', false)
        ->assertSee('action="'.route('portal.espacios.desinfectar', $limpiezaB).'"', false)
        ->assertDontSee('action="'.route('portal.espacios.desinfectar', $disponible).'"', false)
        ->assertDontSee('action="'.route('portal.espacios.desinfectar', $cama).'"', false);
    expect(substr_count($response->getContent(), 'Registrar desinfección'))->toBe(2);
});

it('omite el grupo sin espacios y muestra el vacío cuando no hay ninguno', function (): void {
    $administrador = UserFactory::new()->administrador()->create();

    $this->actingAs($administrador)
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))
        ->assertOk()
        ->assertSee('Todavía no hay espacios clínicos registrados.');

    EspacioClinicoFactory::new()->quirofano()->create();

    $this->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))
        ->assertOk()
        ->assertSee('id="spaces-quirofano-heading"', false)
        ->assertDontSee('id="spaces-hospitalizacion-heading"', false)
        ->assertDontSee('Todavía no hay espacios clínicos registrados.');
});

it('ofrece agregar espacios solo al administrador y plegado sin errores', function (): void {
    $administrador = UserFactory::new()->administrador()->create();
    $veterinario = ProfesionalFactory::new()->veterinario()->create()->user;

    $detalles = espaciosAgrupadosDetalles(
        $this->actingAs($administrador)->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))->assertOk(),
    );
    expect($detalles)->not->toBeNull()
        ->and($detalles->hasAttribute('open'))->toBeFalse();

    $this->actingAs($veterinario)
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))
        ->assertOk()
        ->assertDontSee('action="'.route('portal.espacios.store').'"', false);
});

it('despliega el alta de espacios cuando el nombre se rechaza', function (): void {
    EspacioClinicoFactory::new()->create(['nombre' => 'Quirófano A']);

    $response = $this->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.hospitalizaciones.index'))
        ->followingRedirects()
        ->post(route('portal.espacios.store'), ['nombre' => 'Quirófano A', 'tipo' => 'quirofano'])
        ->assertOk();

    expect(espaciosAgrupadosDetalles($response)?->hasAttribute('open'))->toBeTrue();
});

it('despliega el alta de espacios cuando el tipo se rechaza', function (): void {
    $response = $this->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.hospitalizaciones.index'))
        ->followingRedirects()
        ->post(route('portal.espacios.store'), ['nombre' => 'Sala nueva', 'tipo' => 'consultorio'])
        ->assertOk();

    expect(espaciosAgrupadosDetalles($response)?->hasAttribute('open'))->toBeTrue();
    $this->assertDatabaseMissing('espacios_clinicos', ['nombre' => 'Sala nueva']);
});

it('mantiene plegado el alta de espacios cuando falla otro formulario', function (): void {
    $this->actingAs(UserFactory::new()->administrador()->create())
        ->from(route('portal.hospitalizaciones.index'))
        ->post(route('portal.hospitalizaciones.store'), [])
        ->assertSessionHasErrorsIn('ingreso', ['atencion_id', 'espacio_id']);

    /*
     * Los errores del ingreso siguen en la sesión flash al abrir la pestaña de
     * espacios: no deben desplegar su formulario.
     */
    $response = $this->get(route('portal.hospitalizaciones.index', ['pestana' => 'espacios']))->assertOk();

    expect(espaciosAgrupadosDetalles($response))->not->toBeNull()
        ->and(espaciosAgrupadosDetalles($response)->hasAttribute('open'))->toBeFalse();
});

it('repite las mismas opciones escapadas de insumos en los tres selects de cada cirugía vencida', function (): void {
    $primera = espaciosAgrupadosCirugiaVencida('1');
    $segunda = espaciosAgrupadosCirugiaVencida('2');
    $malicioso = ProductoFactory::new()->conStock(5)->create(['nombre' => '<b>x</b>', 'unidad_base' => 'pieza']);
    $sutura = ProductoFactory::new()->conStock(5)->create(['nombre' => 'Sutura', 'unidad_base' => 'pieza']);
    $esperadas = ['Sin insumo adicional', '<b>x</b> (pieza)', 'Sutura (pieza)'];

    $response = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']))
        ->assertOk()
        ->assertSee('<option value="'.$malicioso->id.'">&lt;b&gt;x&lt;/b&gt; (pieza)</option>', false)
        ->assertSee('<option value="'.$sutura->id.'">Sutura (pieza)</option>', false)
        ->assertDontSee('<b>x</b>', false);

    foreach ([$primera, $segunda] as $cirugia) {
        foreach (range(0, 2) as $indice) {
            expect(espaciosAgrupadosTextos($response, '//select[@id="supply-'.$cirugia->id.'-'.$indice.'"]/option'))
                ->toBe($esperadas);
        }
    }
});
