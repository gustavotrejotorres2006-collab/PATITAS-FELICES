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

it('muestra los términos con la política de anticipo configurada', function (): void {
    config([
        'clinica.anticipo.porcentaje' => 40,
        'clinica.anticipo.minimo' => '150.00',
        'clinica.anticipo.horas_reembolso' => 48,
    ]);

    $this->get(route('legal.terminos'))
        ->assertOk()
        ->assertSee('Términos y condiciones')
        ->assertSee('40 %')
        ->assertSee('$150.00')
        ->assertSee('48 horas')
        ->assertSee(route('legal.privacidad'));
});

it('enlaza las páginas legales desde el pie del sitio público', function (): void {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(route('legal.privacidad'))
        ->assertSee(route('legal.terminos'));
});
