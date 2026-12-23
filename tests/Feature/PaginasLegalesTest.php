<?php

use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('muestra el aviso de privacidad sin iniciar sesión', function (): void {
    $this->get(route('legal.privacidad'))
        ->assertOk()
        ->assertSee('Aviso de privacidad')
        ->assertSee('Tus derechos (ARCO)')
        ->assertSee('Mercado Pago')
        ->assertSee('Al pagar en línea le enviamos tu correo electrónico')
        ->assertSee('Google');
});

it('muestra los términos con citas en línea sin anticipo', function (): void {
    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Términos y condiciones')
        ->assertSee('Agendar una cita en línea no tiene costo ni requiere anticipo')
        ->assertDontSee('Para apartar un horario se paga un anticipo')
        ->assertSee(route('legal.privacidad'));
});

it('enlaza las páginas legales desde el pie del sitio público', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('legal.privacidad'))
        ->assertSee(route('legal.terminos'))
        ->assertSee(route('legal.terminos').'#devoluciones');
});

it('describe en los términos las formas de acceso disponibles', function (bool $google, bool $correo, string $esperado): void {
    config([
        'services.google.client_id' => $google ? 'cliente-de-prueba' : null,
        'services.google.client_secret' => $google ? 'secreto-de-prueba' : null,
        'mail.default' => $correo ? 'array' : 'smtp',
        'mail.from.address' => $correo ? 'clinica@example.com' : null,
    ]);

    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee("Inicias sesión con {$esperado}, y eres responsable");
})->with([
    'Google y correo' => [true, true, 'tu cuenta de Google o con tu correo y contraseña'],
    'Google sin correo saliente' => [true, false, 'tu cuenta de Google o con tu correo y contraseña'],
    'solo correo' => [false, true, 'tu correo y contraseña'],
    'ninguna configurada' => [false, false, 'tu correo y contraseña'],
]);

it('publica en los términos el límite de citas configurado', function (int $maximo, string $esperado): void {
    config(['clinica.citas_en_linea.maximo_abiertas' => $maximo]);

    $this->get(route('legal.terminos'))->assertOk()->assertSee($esperado);
})->with([
    'una' => [1, 'hasta 1 cita futura pendiente o confirmada'],
    'cinco' => [5, 'hasta 5 citas futuras pendientes o confirmadas'],
]);

it('identifica a la clínica en los términos y omite los datos vacíos', function (): void {
    config([
        'clinica.contacto.direccion' => 'Calle de Prueba 10',
        'clinica.contacto.telefono' => '5550000000',
        'clinica.contacto.correo' => 'clinica@example.com',
    ]);

    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('con domicilio en Calle de Prueba 10.')
        ->assertSee('al teléfono 5550000000 o en el correo');

    config([
        'clinica.contacto.direccion' => null,
        'clinica.contacto.telefono' => null,
        'clinica.contacto.correo' => null,
    ]);

    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Quiénes somos')
        ->assertDontSee('con domicilio en')
        ->assertDontSee('Puedes comunicarte con nosotros');
});

it('explica la cuenta con correo y el almacenamiento del navegador en el aviso de privacidad', function (): void {
    $this->get(route('legal.privacidad'))
        ->assertOk()
        ->assertSee('tu contraseña cifrada')
        ->assertSee('almacenamiento de tu navegador');
});

it('aclara que los precios no incluyen impuestos y que no se factura', function (): void {
    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('en pesos mexicanos y no incluyen impuestos')
        ->assertSee('No emitimos facturas fiscales')
        ->assertDontSee('e incluyen impuestos');

    $this->get(route('legal.privacidad'))->assertOk()->assertDontSee('fiscales');
});

it('publica la política de devoluciones con el plazo que aplica el sistema', function (int $dias, string $esperado): void {
    config(['clinica.devoluciones.plazo_dias' => $dias]);

    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('id="devoluciones"', false)
        ->assertSee($esperado)
        ->assertSee('los servicios ya prestados no se reembolsan')
        ->assertSee('Ley Federal de Protección al Consumidor');
})->with([
    'un día' => [1, 'tienes 1 día natural desde'],
    'quince días' => [15, 'tienes 15 días naturales desde'],
]);

it('enlaza la política de devoluciones desde la tienda y el carrito', function (): void {
    $producto = ProductoFactory::new()->conStock(3)->create(['publicado_tienda' => true]);
    $enlace = route('legal.terminos').'#devoluciones';

    $this->actingAs(UserFactory::new()->propietario()->create())
        ->withSession(['carrito' => [$producto->id => '1.000']]);

    foreach ([
        route('cliente.tienda.index'),
        route('cliente.tienda.show', $producto),
        route('cliente.carrito.index'),
    ] as $url) {
        $contenido = $this->get($url)->assertOk()->getContent();

        expect(substr_count($contenido, $enlace))->toBe(2, "Falta el enlace junto a la compra o en el pie de {$url}.");
    }
});
