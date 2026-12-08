<?php

/**
 * Selectores y formularios del panel de inventario (`InventarioController::index`).
 *
 * - «Registrar consumo» (panel de inventario) y «Recibir compra»
 *   (`CompraController::create`) listan todos los productos activos, aunque la
 *   tabla de productos se pagine a 15, y nunca los inactivos.
 * - El campo oculto `formulario` evita que el `nombre` de un formulario con
 *   errores aparezca en el otro, y no impide registrar productos ni proveedores.
 */

use Database\Factories\ProductoFactory;
use Database\Factories\UserFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function (): void {
    $this->actingAs(UserFactory::new()->administrador()->create());
});

/**
 * Consulta XPath sobre el HTML de la respuesta.
 */
function selectoresInventarioXPath(TestResponse $response): DOMXPath
{
    $documento = new DOMDocument;
    libxml_use_internal_errors(true);
    $documento->loadHTML('<?xml encoding="UTF-8">'.$response->getContent());
    libxml_clear_errors();

    return new DOMXPath($documento);
}

/**
 * Valores no vacíos de las opciones del select con el nombre indicado.
 *
 * @return list<int>
 */
function selectoresInventarioOpciones(TestResponse $response, string $nombre): array
{
    $opciones = selectoresInventarioXPath($response)
        ->query('//select[@name="'.$nombre.'"]/option[@value!=""]');

    return collect(iterator_to_array($opciones))
        ->map(fn (DOMElement $opcion): int => (int) $opcion->getAttribute('value'))
        ->values()
        ->all();
}

/**
 * Valor del primer input que cumple la expresión XPath.
 */
function selectoresInventarioValor(TestResponse $response, string $expresion): string
{
    $input = selectoresInventarioXPath($response)->query($expresion)->item(0);

    expect($input)->toBeInstanceOf(DOMElement::class);

    return $input->getAttribute('value');
}

/**
 * Datos válidos para registrar un producto desde el formulario.
 *
 * @return array<string, mixed>
 */
function selectoresInventarioProducto(array $atributos = []): array
{
    return $atributos + [
        'formulario' => 'producto',
        'codigo' => 'GASA-001',
        'nombre' => 'Gasa estéril',
        'unidad_base' => 'pieza',
        'costo_referencia' => 1,
        'precio_venta' => 2,
        'stock_minimo' => 0,
        'venta_publico' => '1',
        'uso_interno' => '0',
        'maneja_lote' => '0',
        'maneja_caducidad' => '0',
    ];
}

it('lista en consumo todos los productos activos aunque la tabla se pagine', function (): void {
    $activos = collect(range(1, 16))
        ->map(fn (int $numero) => ProductoFactory::new()->create(['nombre' => sprintf('Producto %02d', $numero)]));
    ProductoFactory::new()->inactivo()->create(['nombre' => 'Producto 00 inactivo']);

    $response = $this->get(route('portal.inventario.index'))
        ->assertOk()
        ->assertViewHas('productos', fn (LengthAwarePaginator $productos): bool => $productos->count() === 15);

    expect(selectoresInventarioOpciones($response, 'producto_id'))->toBe($activos->pluck('id')->all());
});

it('lista al recibir una compra todos los productos activos y nunca los inactivos', function (): void {
    $activos = collect(range(1, 16))
        ->map(fn (int $numero) => ProductoFactory::new()->create(['nombre' => sprintf('Producto %02d', $numero)]));
    ProductoFactory::new()->inactivo()->create(['nombre' => 'Producto 00 inactivo']);

    $response = $this->get(route('portal.inventario.compras.create'))->assertOk();

    expect(selectoresInventarioOpciones($response, 'detalles[0][producto_id]'))->toBe($activos->pluck('id')->all());
});

it('no rellena el nombre del producto con el de un proveedor rechazado', function (): void {
    $response = $this->from(route('portal.inventario.index'))
        ->followingRedirects()
        ->post(route('portal.inventario.proveedores.store'), [
            'formulario' => 'proveedor',
            'nombre' => 'Distribuidora Norte',
            'email' => 'no-es-correo',
        ])
        ->assertOk();

    $accionProveedor = route('portal.inventario.proveedores.store');
    expect(selectoresInventarioValor($response, '//input[@id="nombre"]'))->toBe('')
        ->and(selectoresInventarioValor($response, '//form[@action="'.$accionProveedor.'"]//input[@name="nombre"]'))->toBe('Distribuidora Norte');
    $this->assertDatabaseMissing('proveedores', ['nombre' => 'Distribuidora Norte']);
});

it('no rellena el nombre del proveedor con el de un producto rechazado', function (): void {
    $response = $this->from(route('portal.inventario.index'))
        ->followingRedirects()
        ->post(route('portal.inventario.productos.store'), selectoresInventarioProducto(['codigo' => '']))
        ->assertOk();

    $accionProveedor = route('portal.inventario.proveedores.store');
    expect(selectoresInventarioValor($response, '//input[@id="nombre"]'))->toBe('Gasa estéril')
        ->and(selectoresInventarioValor($response, '//form[@action="'.$accionProveedor.'"]//input[@name="nombre"]'))->toBe('');
    $this->assertDatabaseMissing('productos', ['nombre' => 'Gasa estéril']);
});

it('registra productos y proveedores aunque reciban el campo formulario', function (): void {
    $this->post(route('portal.inventario.productos.store'), selectoresInventarioProducto())
        ->assertRedirect(route('portal.inventario.index'))
        ->assertSessionHasNoErrors();
    $this->post(route('portal.inventario.proveedores.store'), [
        'formulario' => 'proveedor',
        'nombre' => 'Distribuidora Norte',
    ])
        ->assertRedirect(route('portal.inventario.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('productos', ['codigo' => 'GASA-001', 'nombre' => 'Gasa estéril', 'estado' => 'activo']);
    $this->assertDatabaseHas('proveedores', ['nombre' => 'Distribuidora Norte', 'estado' => 'activo']);
});
