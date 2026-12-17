<?php

/**
 * Formato de la cantidad del carrito.
 *
 * Solo se aceptan dígitos con hasta tres decimales: entradas que PHP considera
 * numéricas pero que el cálculo decimal no admite (`+5`, `.5`, `1e3`) deben
 * rechazarse con 422 en lugar de provocar un error 500.
 */

use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

dataset('cantidades con formato inválido', ['+5', '.5', '1e3', '-1', '5.', '12345']);

it('rechaza con 422 una cantidad con formato inválido al agregar al carrito', function (string $cantidad): void {
    $producto = ProductoFactory::new()->conStock(4)->create(['publicado_tienda' => true]);

    $this->actingAs(UserFactory::new()->propietario()->create())
        ->postJson(route('cliente.carrito.store'), [
            'producto_id' => $producto->id,
            'cantidad' => $cantidad,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cantidad');
})->with('cantidades con formato inválido');

it('rechaza con 422 una cantidad con formato inválido al actualizar el carrito', function (string $cantidad): void {
    $producto = ProductoFactory::new()->conStock(4)->create(['publicado_tienda' => true]);

    $this->actingAs(UserFactory::new()->propietario()->create())
        ->putJson(route('cliente.carrito.update', $producto), ['cantidad' => $cantidad])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('cantidad');
})->with('cantidades con formato inválido');

it('acepta en el carrito una cantidad con hasta tres decimales', function (): void {
    $producto = ProductoFactory::new()->conStock(4)->create(['publicado_tienda' => true]);

    $this->actingAs(UserFactory::new()->propietario()->create())
        ->post(route('cliente.carrito.store'), [
            'producto_id' => $producto->id,
            'cantidad' => '0.250',
        ])
        ->assertSessionHasNoErrors()
        ->assertSessionHas('carrito', [$producto->id => '0.250']);
});
