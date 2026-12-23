<?php

use App\Services\PreguntasFrecuentesService;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

function respuestaDe(string $id): array
{
    return collect(app(PreguntasFrecuentesService::class)->entradas(null))->firstWhere('id', $id);
}

it('ofrece el asistente en el sitio público y aclara lo que es', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Abrir el asistente de preguntas frecuentes')
        ->assertSee('Asistente virtual de preguntas frecuentes')
        ->assertDontSee('<template data-tema', false);
});

it('entrega las respuestas y la de «no sé» a quien abre el panel', function (): void {
    $this->get(route('preguntas-frecuentes'))
        ->assertOk()
        ->assertSee('data-tema="desconocida"', false)
        ->assertSee('No tengo una respuesta para eso')
        ->assertSee(route('legal.terminos').'#devoluciones');
});

it('lo ofrece en el portal del cliente, salvo en carrito y pedidos', function (): void {
    $cliente = UserFactory::new()->conRol('Propietario')->create();

    $this->actingAs($cliente)->get(route('cliente.inicio'))->assertOk()->assertSee('Abrir el asistente');
    $this->actingAs($cliente)->get(route('cliente.carrito.index'))->assertOk()->assertDontSee('Abrir el asistente');
    $this->actingAs($cliente)->get(route('cliente.pedidos.index'))->assertOk()->assertDontSee('Abrir el asistente');
});

it('responde con los plazos y límites configurados', function (): void {
    config(['clinica.devoluciones.plazo_dias' => 12, 'clinica.citas_en_linea.maximo_abiertas' => 7]);

    expect(implode(' ', respuestaDe('devoluciones')['lineas']))->toContain('12 días naturales')
        ->and(implode(' ', respuestaDe('limite')['lineas']))->toContain('hasta 7 citas')
        ->and(implode(' ', respuestaDe('precios')['lineas']))->toContain('no incluyen impuestos');
});

it('no inventa datos de contacto que la clínica no ha capturado', function (): void {
    config(['clinica.contacto' => ['telefono' => null, 'whatsapp' => null, 'correo' => null, 'direccion' => null, 'horario' => null]]);

    expect(implode(' ', respuestaDe('horario')['lineas']))->toContain('Todavía no tengo el horario')
        ->and(respuestaDe('contacto')['enlaces'])->toBe([['texto' => 'Datos de contacto', 'url' => route('home').'#contacto']]);
});

it('usa los datos de contacto capturados', function (): void {
    config(['clinica.contacto' => ['telefono' => '55 1234 5678', 'whatsapp' => null, 'correo' => null, 'direccion' => null, 'horario' => 'Lunes a viernes de 9 a 18']]);

    expect(respuestaDe('horario')['lineas'])->toBe(['Nuestro horario: Lunes a viernes de 9 a 18'])
        ->and(respuestaDe('salud')['enlaces'][0])->toBe(['texto' => 'Llamar a la clínica', 'url' => 'tel:5512345678']);
});

it('protege la ventana del desplazamiento suave del sitio y permite minimizarla o cerrarla', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('data-lenis-prevent', false)
        ->assertSee('x-on:wheel="rueda"', false)
        ->assertSee('Minimizar el chat')
        ->assertSee('Cerrar el chat');
});
