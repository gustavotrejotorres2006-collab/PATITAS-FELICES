<?php

/**
 * Descubrimiento del sitio público por buscadores y herramientas de IA:
 * sitemap.xml, llms.txt, robots.txt, metadatos y datos estructurados.
 */

use App\Services\ConfiguracionClinicaService;
use App\Services\SitioPublicoService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/** @param  array<string, ?string>  $datos */
function descubribleContacto(array $datos): void
{
    app(ConfiguracionClinicaService::class)->actualizar($datos, UserFactory::new()->administrador()->create()->id, null, null);
}

/** @return array<string, mixed> */
function descubribleJsonLd(string $html): array
{
    expect(preg_match('#<script type="application/ld\+json" nonce="[^"]+">(.*?)</script>#s', $html, $partes))->toBe(1);

    return json_decode($partes[1], true, flags: JSON_THROW_ON_ERROR);
}

it('publica un sitemap válido solo con páginas públicas que responden', function (): void {
    $respuesta = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
    $xml = simplexml_load_string($respuesta->getContent());
    $urls = array_map(fn ($url): string => (string) $url->loc, iterator_to_array($xml->url, false));

    expect($urls)->toBe([route('home'), route('registro'), route('legal.terminos'), route('legal.privacidad')]);

    foreach ($urls as $url) {
        $this->get($url)->assertOk();
    }
});

it('describe la clínica en llms.txt con los datos capturados', function (): void {
    descubribleContacto(['telefono' => '55 1234 5678', 'horario' => "Lunes a viernes\n9:00 a 18:00"]);

    $this->get('/llms.txt')
        ->assertOk()
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertSeeInOrder(['# Patitas Felices', '## Servicios', '- Teléfono: 55 1234 5678', '- Horario: Lunes a viernes 9:00 a 18:00', '¿Cómo agendo una cita?', route('legal.terminos')], false)
        ->assertDontSee('Dirección:')
        ->assertDontSee('/portal')
        ->assertDontSee('/mi-cuenta');
});

it('remite a la portada en llms.txt si no hay contacto capturado', function (): void {
    descubribleContacto(array_fill_keys(ConfiguracionClinicaService::CAMPOS, null));

    $this->get('/llms.txt')->assertOk()->assertSee('- Datos de contacto: '.route('home').'#contacto', false);
});

it('anuncia el sitemap en robots.txt', function (): void {
    expect(file_get_contents(public_path('robots.txt')))->toMatch('#^Sitemap: https://\S+/sitemap\.xml$#m');
});

it('incluye URL canónica, Open Graph y datos estructurados en la portada', function (): void {
    descubribleContacto([
        'telefono' => '55 1234 5678',
        'direccion' => 'Calle </script><script>alert(1)</script> 5',
        'facebook_url' => 'https://facebook.com/patitas',
    ]);

    $html = $this->get(route('home').'?utm_source=x')
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.route('home').'">', false)
        ->assertSee('<meta property="og:title" content="Cuidado veterinario con cariño">', false)
        ->assertSee('<meta property="og:image" content="'.asset(SitioPublicoService::IMAGEN).'">', false)
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertDontSee('noindex', false)
        ->getContent();

    expect(descubribleJsonLd($html))
        ->toMatchArray([
            '@type' => 'VeterinaryCare',
            'name' => 'Patitas Felices',
            'telephone' => '55 1234 5678',
            'address' => 'Calle </script><script>alert(1)</script> 5',
            'sameAs' => ['https://facebook.com/patitas'],
        ])
        ->not->toHaveKeys(['email', 'aggregateRating', 'review', 'openingHours'])
        ->and(getimagesize(public_path(SitioPublicoService::IMAGEN)))->toMatchArray([0 => 1200, 1 => 630]);
});

it('no ofrece a los buscadores el acceso ni las páginas de error', function (string $ruta): void {
    $this->get($ruta)
        ->assertSee('<meta name="robots" content="noindex">', false)
        ->assertDontSee('rel="canonical"', false)
        ->assertDontSee('application/ld+json', false);
})->with(['/login', '/recuperar-contrasena', '/no-existe']);
