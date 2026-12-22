<?php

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
        ->assertSee(route('legal.terminos'));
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
    'solo Google' => [true, false, 'tu cuenta de Google'],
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
