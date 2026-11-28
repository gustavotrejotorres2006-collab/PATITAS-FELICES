<?php

/**
 * Localización al español (P-15): la aplicación usa `es` como idioma y los
 * mensajes predeterminados de validación y los textos de la paginación de
 * Laravel se muestran en español.
 */

use Database\Factories\PropietarioFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('responde en español una regla de validación sin mensaje personalizado', function (): void {
    $this->actingAs(UserFactory::new()->administrador()->create())
        ->post(route('portal.espacios.store'), ['tipo' => 'quirofano'])
        ->assertSessionHasErrorsIn('espacio', ['nombre' => 'El campo nombre es obligatorio.']);
});

it('traduce los atributos comunes en los mensajes de validación', function (): void {
    expect(__('validation.required', ['attribute' => __('validation.attributes.password')]))
        ->toBe('El campo contraseña es obligatorio.');
});

it('muestra en español los textos de la paginación', function (): void {
    PropietarioFactory::new()->count(16)->create();

    $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.propietarios.index'))
        ->assertOk()
        ->assertSee('Mostrando')
        ->assertSee('resultados')
        ->assertSee('Navegación de la paginación')
        ->assertDontSee('Showing')
        ->assertDontSee('Pagination Navigation');
});
