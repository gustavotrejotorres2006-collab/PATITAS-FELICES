<?php

/**
 * Textos que orientan al personal: total de un pedido según su pago, listas
 * vacías por una búsqueda, nombres de campos en los errores y página 404.
 */

use Database\Factories\PedidoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Vite;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    Vite::useHotFile(storage_path('framework/testing/hot-inexistente'));
});

it('solo dice «Total pagado» cuando el pedido se cobró', function (string $estado, string $etiqueta): void {
    $pedido = PedidoFactory::new()->create(['estado' => $estado, 'reservado_hasta' => now()->addMinutes(20)]);

    $respuesta = $this->actingAs(UserFactory::new()->administrador()->create())
        ->get(route('portal.pedidos.show', $pedido))
        ->assertOk()
        ->assertSee($etiqueta);

    if ($etiqueta !== 'Total pagado') {
        $respuesta->assertDontSee('Total pagado');
    }
})->with([
    'pendiente' => ['pendiente_pago', 'Total por pagar'],
    'cancelado' => ['cancelado', 'Total'],
    'pagado' => ['pagado', 'Total pagado'],
    'entregado' => ['entregado', 'Total pagado'],
]);

it('distingue una búsqueda sin resultados de una lista sin registros', function (string $ruta, string $sinResultados, string $sinRegistros): void {
    $this->actingAs(UserFactory::new()->administrador()->create());

    $this->get(route($ruta, ['buscar' => 'zzz-inexistente']))
        ->assertOk()
        ->assertSee($sinResultados)
        ->assertDontSee($sinRegistros);

    $this->get(route($ruta))
        ->assertOk()
        ->assertSee($sinRegistros)
        ->assertDontSee($sinResultados);
})->with([
    'ventas' => ['portal.ventas.index', 'Ninguna venta coincide', 'Aún no hay ventas registradas'],
    'compras' => ['portal.inventario.compras.index', 'Ninguna compra coincide', 'Aún no se han recibido compras'],
    'inventario' => ['portal.inventario.index', 'Ningún producto coincide', 'Todavía no hay productos registrados'],
    'proveedores' => ['portal.inventario.proveedores.index', 'No encontramos proveedores', 'Aún no hay proveedores'],
    'pedidos' => ['portal.pedidos.index', 'Ningún pedido coincide', 'No hay pedidos registrados'],
    'citas' => ['portal.citas.index', 'Ninguna cita coincide', 'No hay citas próximas'],
]);

it('nombra los campos de la cita sin identificadores técnicos', function (): void {
    $this->actingAs(UserFactory::new()->recepcionista()->create())
        ->post(route('portal.citas.store'), [])
        ->assertSessionHasErrors([
            'propietario_id' => 'El campo propietario es obligatorio.',
            'mascota_id' => 'El campo mascota es obligatorio.',
            'profesional_id' => 'El campo profesional es obligatorio.',
        ]);
});

it('la página 404 reconoce la sesión iniciada', function (string $rol, string $acceso): void {
    $this->actingAs(UserFactory::new()->{$rol}()->create())
        ->get('/direccion/que-no-existe')
        ->assertNotFound()
        ->assertSee($acceso)
        ->assertDontSee('Iniciar sesión');
})->with([
    'personal' => ['recepcionista', 'Ir al portal'],
    'cliente' => ['propietario', 'Ir a mi cuenta'],
]);

it('las direcciones inexistentes pasan por la sesión sin quedar como página anterior', function (): void {
    expect(collect(Route::getRoutes()->getRoutes())->first->isFallback->gatherMiddleware())->toContain('web');

    $this->get(route('login'))->assertOk();
    $this->get('/imagen-que-falta.png')->assertNotFound()->assertSee('Iniciar sesión');

    expect(session()->previousUrl())->toBe(route('login'));
});
