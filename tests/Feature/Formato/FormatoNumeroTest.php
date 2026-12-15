<?php

/**
 * Formato de cantidades e importes para las vistas (`App\Services\FormatoNumero`).
 *
 * Lógica pura sin framework: no necesita `TestCase` ni base de datos.
 */

use App\Services\FormatoNumero;

it('quita los ceros no significativos de las cantidades', function (string|int|float|null $valor, string $esperado): void {
    expect(FormatoNumero::cantidad($valor))->toBe($esperado);
})->with([
    'unidad de decimal(12,3)' => ['1.000', '1'],
    'medio' => ['1.500', '1.5'],
    'dos decimales' => ['2.250', '2.25'],
    'tres decimales' => ['0.125', '0.125'],
    'miles' => ['1000.000', '1,000'],
    'miles con decimal' => ['1250.500', '1,250.5'],
    'entero' => [7, '7'],
    'flotante' => [3.5, '3.5'],
    'cero' => ['0.000', '0'],
    'negativo' => ['-2.500', '-2.5'],
    'negativo que redondea a cero' => ['-0.0004', '0'],
    'nulo' => [null, '0'],
    'vacío' => ['', '0'],
]);

it('redondea las cantidades al máximo de decimales indicado', function (): void {
    expect(FormatoNumero::cantidad('1.2346'))->toBe('1.235')
        ->and(FormatoNumero::cantidad('1.2500', 0))->toBe('1');
});

it('formatea cantidades para un campo numérico sin separador de miles', function (string|int|float|null $valor, string $esperado): void {
    expect(FormatoNumero::cantidadParaCampo($valor))->toBe($esperado);
})->with([
    'unidad' => ['1.000', '1'],
    'miles con decimal' => ['1250.500', '1250.5'],
    'cero' => ['0.000', '0'],
    'nulo deja el campo vacío' => [null, ''],
    'vacío deja el campo vacío' => ['', ''],
]);

it('muestra la moneda siempre con dos decimales', function (string|int|float|null $importe, string $esperado): void {
    expect(FormatoNumero::moneda($importe))->toBe($esperado);
})->with([
    'sin decimales' => ['150', '$150.00'],
    'un decimal' => ['1234.5', '$1,234.50'],
    'decimal(12,2)' => ['99.90', '$99.90'],
    'entero' => [20, '$20.00'],
    'cero' => ['0.00', '$0.00'],
    'negativo' => ['-50', '-$50.00'],
    'negativo que redondea a cero' => ['-0.001', '$0.00'],
    'nulo' => [null, '$0.00'],
]);

it('conserva los decimales significativos de un costo unitario hasta el máximo indicado', function (): void {
    expect(FormatoNumero::moneda('12.3450', 4))->toBe('$12.345')
        ->and(FormatoNumero::moneda('12.0000', 4))->toBe('$12.00')
        ->and(FormatoNumero::moneda('12.3456', 1))->toBe('$12.35');
});
