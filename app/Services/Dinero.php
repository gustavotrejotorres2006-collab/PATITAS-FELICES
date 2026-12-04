<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Conversión de importes monetarios entre su representación decimal (las
 * columnas `decimal(12,2)` y la entrada de los formularios) y centavos enteros.
 *
 * Los servicios operan siempre en centavos para evitar los errores de redondeo
 * de los números de coma flotante; solo se convierte a texto decimal al
 * guardar en la base de datos o al mostrar el importe.
 */
final class Dinero
{
    /**
     * Máximo de dígitos de la parte entera: mantiene los centavos dentro de un
     * entero de 64 bits con holgura (y por encima de `decimal(12,2)`).
     */
    private const DIGITOS_ENTEROS_MAXIMOS = 13;

    /**
     * Convierte un importe con como máximo dos decimales en centavos.
     *
     * Admite el mismo formato que la regla de validación `decimal:0,2`
     * (`10`, `10.5`, `10.50`, `.5`, `+10`, `-3.25`). Los `float` deben
     * representar un importe exacto de centavos (por ejemplo, `10.5`).
     *
     * @throws InvalidArgumentException Si el valor no es un importe válido o tiene más de dos decimales.
     */
    public static function aCentavos(string|int|float $importe): int
    {
        if (is_int($importe)) {
            return $importe * 100;
        }

        if (is_float($importe)) {
            return self::flotanteACentavos($importe);
        }

        $texto = trim($importe);

        if (preg_match('/^([+-]?)(\d*)(?:\.(\d{0,2}))?$/', $texto, $partes) !== 1) {
            throw new InvalidArgumentException('El importe debe ser un número con como máximo dos decimales.');
        }

        $enteros = ltrim($partes[2], '0');
        $decimales = $partes[3] ?? '';

        if ($partes[2] === '' && $decimales === '') {
            throw new InvalidArgumentException('El importe debe ser un número con como máximo dos decimales.');
        }

        if (strlen($enteros) > self::DIGITOS_ENTEROS_MAXIMOS) {
            throw new InvalidArgumentException('El importe excede el máximo admitido.');
        }

        $centavos = (int) ($enteros === '' ? '0' : $enteros) * 100 + (int) str_pad($decimales, 2, '0');

        return $partes[1] === '-' ? -$centavos : $centavos;
    }

    /**
     * Convierte centavos en un importe decimal con dos decimales y sin
     * separador de miles (`123456` → `'1234.56'`, `-50` → `'-0.50'`), apto para
     * guardar en columnas `decimal(12,2)`.
     */
    public static function deCentavos(int $centavos): string
    {
        $absoluto = abs($centavos);

        return sprintf('%s%d.%02d', $centavos < 0 ? '-' : '', intdiv($absoluto, 100), $absoluto % 100);
    }

    /**
     * Formatea centavos para mostrarlos (`123456` → `'$1,234.56'`, `-50` → `'-$0.50'`).
     */
    public static function formatear(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').'$'.number_format(abs($centavos) / 100, 2);
    }

    /**
     * Convierte un `float` en centavos exigiendo que no tenga más de dos
     * decimales. Se redondea a cuatro decimales antes de analizarlo para
     * absorber el error de representación binaria (`0.1 + 0.2` → `0.3`).
     *
     * @throws InvalidArgumentException
     */
    private static function flotanteACentavos(float $importe): int
    {
        if (! is_finite($importe)) {
            throw new InvalidArgumentException('El importe debe ser un número con como máximo dos decimales.');
        }

        return self::aCentavos(rtrim(rtrim(sprintf('%.4F', $importe), '0'), '.'));
    }
}
