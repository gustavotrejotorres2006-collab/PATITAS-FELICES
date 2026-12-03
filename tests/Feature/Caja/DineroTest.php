<?php

/**
 * Conversión de importes a centavos enteros y de vuelta (`App\Services\Dinero`).
 *
 * Lógica pura sin framework: no necesita `TestCase` ni base de datos.
 */

use App\Services\Dinero;

it('convierte importes válidos a centavos', function (string|int|float $importe, int $centavos): void {
    expect(Dinero::aCentavos($importe))->toBe($centavos);
})->with([
    'entero' => [500, 50000],
    'texto sin decimales' => ['500', 50000],
    'un decimal' => ['10.5', 1050],
    'dos decimales' => ['10.05', 1005],
    'solo decimales' => ['.5', 50],
    'punto final' => ['7.', 700],
    'signo positivo' => ['+3.25', 325],
    'negativo' => ['-3.25', -325],
    'ceros a la izquierda' => ['0007.10', 710],
    'decimal de la base de datos' => ['999999.99', 99999999],
    'float exacto' => [10.5, 1050],
    'float con error binario' => [0.1 + 0.2, 30],
]);

it('rechaza importes con más de dos decimales o que no son números', function (string|float $importe): void {
    expect(fn () => Dinero::aCentavos($importe))->toThrow(InvalidArgumentException::class);
})->with([
    'tres decimales' => ['10.005'],
    'texto' => ['diez'],
    'vacío' => [''],
    'solo punto' => ['.'],
    'notación científica' => ['1e3'],
    'separador de miles' => ['1,000.00'],
    'float con tres decimales' => [12.345],
    'infinito' => [INF],
    'demasiados dígitos' => ['12345678901234'],
]);

it('convierte centavos a texto decimal y los formatea', function (int $centavos, string $decimal, string $formateado): void {
    expect(Dinero::deCentavos($centavos))->toBe($decimal)
        ->and(Dinero::formatear($centavos))->toBe($formateado);
})->with([
    'cero' => [0, '0.00', '$0.00'],
    'centavos' => [5, '0.05', '$0.05'],
    'miles' => [123456, '1234.56', '$1,234.56'],
    'negativo' => [-50, '-0.50', '-$0.50'],
]);
