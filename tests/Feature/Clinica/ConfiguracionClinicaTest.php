<?php

/**
 * Datos públicos de contacto editables desde el portal.
 *
 * - Administrador y Superadministrador los editan; el resto del personal no.
 * - Lo guardado se muestra en el pie del sitio público y se audita sin valores.
 * - Sin datos guardados se usan los de `config/clinica.php`.
 * - El WhatsApp se guarda solo con dígitos y las redes deben ser URL http(s).
 */

use App\Models\Auditoria;
use App\Models\ConfiguracionClinica;
use App\Services\ConfiguracionClinicaService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

/**
 * Datos válidos del formulario.
 *
 * @param  array<string, ?string>  $cambios
 * @return array<string, ?string>
 */
function configuracionClinicaDatos(array $cambios = []): array
{
    return array_merge([
        'telefono' => '52 1 55 1634 9919',
        'whatsapp' => '52 1 55 1634 9919',
        'correo' => 'contacto@clinica.test',
        'direccion' => 'Av. Principal 123, Texcoco',
        'horario' => 'Abierto las 24 horas',
        'facebook_url' => '',
        'instagram_url' => '',
    ], $cambios);
}

it('permite al Administrador y al Superadministrador guardar los datos y los muestra en el sitio público', function (string $rol): void {
    $actor = UserFactory::new()->conRol($rol)->create();

    $this->actingAs($actor)
        ->get(route('portal.configuracion.edit'))
        ->assertOk();

    $this->actingAs($actor)
        ->put(route('portal.configuracion.update'), configuracionClinicaDatos())
        ->assertRedirect(route('portal.configuracion.edit'))
        ->assertSessionHasNoErrors();

    $contacto = app(ConfiguracionClinicaService::class)->contacto();

    expect($contacto['whatsapp'])->toBe('5215516349919')
        ->and($contacto['facebook_url'])->toBeNull()
        ->and(Auditoria::query()->where('accion', 'configuracion_clinica_actualizada')->sole()->datos_nuevos['campos'])
        ->toEqualCanonicalizing(['telefono', 'whatsapp', 'correo', 'direccion', 'horario']);

    auth()->logout();

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('tel:5215516349919', false)
        ->assertSee('https://wa.me/5215516349919', false)
        ->assertSee('mailto:contacto@clinica.test', false)
        ->assertSee('Av. Principal 123, Texcoco')
        ->assertSee('Abierto las 24 horas')
        ->assertDontSee('Redes sociales');
})->with(['Administrador', 'Superadministrador']);

it('audita solo los campos que cambian al editar de nuevo', function (): void {
    $actor = UserFactory::new()->administrador()->create();
    $this->actingAs($actor)->put(route('portal.configuracion.update'), configuracionClinicaDatos());

    $this->actingAs($actor)
        ->put(route('portal.configuracion.update'), configuracionClinicaDatos(['horario' => 'Lunes a sábado']))
        ->assertSessionHasNoErrors();

    expect(ConfiguracionClinica::query()->where('clave', 'contacto.horario')->sole()->valor)->toBe('Lunes a sábado')
        ->and(Auditoria::query()->where('accion', 'configuracion_clinica_actualizada')->latest('id')->first()->datos_nuevos['campos'])
        ->toBe(['horario']);
});

it('rechaza el acceso a Recepcionista y Veterinario', function (string $rol): void {
    $actor = UserFactory::new()->conRol($rol)->create();

    $this->actingAs($actor)->get(route('portal.configuracion.edit'))->assertForbidden();
    $this->actingAs($actor)->put(route('portal.configuracion.update'), configuracionClinicaDatos())->assertForbidden();

    expect(ConfiguracionClinica::query()->exists())->toBeFalse();
})->with(['Recepcionista', 'Veterinario']);

it('rechaza datos no válidos', function (array $cambios, string $campo): void {
    $this->actingAs(UserFactory::new()->administrador()->create())
        ->put(route('portal.configuracion.update'), configuracionClinicaDatos($cambios))
        ->assertSessionHasErrors($campo);

    expect(ConfiguracionClinica::query()->exists())->toBeFalse();
})->with([
    'correo inválido' => [['correo' => 'no-es-correo'], 'correo'],
    'WhatsApp corto' => [['whatsapp' => '12345'], 'whatsapp'],
    'teléfono con letras' => [['telefono' => '55-ABC'], 'telefono'],
    'red con javascript:' => [['facebook_url' => 'javascript:alert(1)'], 'facebook_url'],
    'red sin esquema http' => [['instagram_url' => 'ftp://instagram.com/clinica'], 'instagram_url'],
]);

it('usa los valores de config/clinica.php mientras no haya datos guardados', function (): void {
    config(['clinica.contacto.correo' => 'respaldo@clinica.test']);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('mailto:respaldo@clinica.test', false);
});

it('dirige los botones de agendar al primer medio de contacto disponible', function (array $cambios, string $destino, bool $externo): void {
    app(ConfiguracionClinicaService::class)->actualizar(configuracionClinicaDatos($cambios), UserFactory::new()->administrador()->create()->id, null, null);

    $respuesta = $this->get(route('home'))->assertOk();

    $enlace = fn (string $texto): string => '/href="'.preg_quote(e($destino), '/').'"[^>]*>\s*(?:<span[^>]*>\s*)?'.preg_quote($texto, '/').'/u';

    expect($respuesta->getContent())
        ->toMatch($enlace('Solicitar una cita'))
        ->toMatch($enlace('<span class="sm:hidden">Agendar'));

    if ($externo) {
        $respuesta->assertSee('(se abre en una pestaña nueva)');
    }
})->with([
    'WhatsApp con mensaje' => [[], 'https://wa.me/5215516349919?text=Hola%2C%20me%20gustar%C3%ADa%20agendar%20una%20consulta%20para%20mi%20mascota.', true],
    'teléfono sin WhatsApp' => [['whatsapp' => ''], 'tel:5215516349919', false],
    'correo sin teléfonos' => [['whatsapp' => '', 'telefono' => ''], 'mailto:contacto@clinica.test?subject=Agendar%20una%20consulta', false],
    'sección de contacto sin medios' => [['whatsapp' => '', 'telefono' => '', 'correo' => ''], '#contacto', false],
]);
