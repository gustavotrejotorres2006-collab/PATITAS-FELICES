<?php

namespace App\Services;

/**
 * Formato de los números que se muestran en las vistas.
 *
 * Las cantidades se guardan en columnas `decimal(12,3)` y la base de datos las
 * entrega con todos sus decimales (`'1.000'`, `'2.500'`); impresas tal cual se
 * leen como «mil» o «dos mil quinientos» en la convención mexicana. Este
 * formateador quita los ceros no significativos de las cantidades (`1`,
 * `1.5`, `2.25`) y deja los importes de moneda siempre con dos decimales.
 *
 * Se usa en Blade con `@use('App\Services\FormatoNumero')`. Para importes que
 * ya están en centavos enteros se sigue usando `Dinero::formatear()`.
 */
final class FormatoNumero
{
    /**
     * Decimales de las columnas de cantidad (`decimal(12,3)`).
     */
    public const DECIMALES_CANTIDAD = 3;

    /**
     * Decimales fijos de los importes de moneda.
     */
    private const DECIMALES_MONEDA = 2;

    /**
     * Cantidad para leer en pantalla, con separador de miles y sin ceros
     * decimales no significativos: `'1.000'` → `'1'`, `'1250.500'` →
     * `'1,250.5'`, `'0.250'` → `'0.25'`. Un valor nulo o vacío se muestra como `'0'`.
     */
    public static function cantidad(string|int|float|null $valor, int $decimalesMaximos = self::DECIMALES_CANTIDAD): string
    {
        return self::sinCerosFinales(number_format(self::numero($valor), $decimalesMaximos), 0);
    }

    /**
     * Cantidad para el atributo `value` de un `<input type="number">`: sin
     * separador de miles y sin ceros decimales no significativos
     * (`'1250.500'` → `'1250.5'`). Un valor nulo o vacío devuelve `''` para
     * dejar el campo vacío.
     */
    public static function cantidadParaCampo(string|int|float|null $valor, int $decimalesMaximos = self::DECIMALES_CANTIDAD): string
    {
        if ($valor === null || $valor === '') {
            return '';
        }

        return self::sinCerosFinales(number_format(self::numero($valor), $decimalesMaximos, '.', ''), 0);
    }

    /**
     * Importe de moneda con signo de pesos, separador de miles y al menos dos
     * decimales: `'1234.5'` → `'$1,234.50'`, `-50` → `'-$50.00'`. Con
     * `$decimalesMaximos` mayor que dos (costos unitarios de `decimal(12,4)`)
     * se conservan los decimales significativos: `'12.3450'` → `'$12.345'`.
     */
    public static function moneda(string|int|float|null $importe, int $decimalesMaximos = self::DECIMALES_MONEDA): string
    {
        $numero = self::numero($importe);
        $decimalesMaximos = max(self::DECIMALES_MONEDA, $decimalesMaximos);
        $texto = self::sinCerosFinales(number_format(abs($numero), $decimalesMaximos), self::DECIMALES_MONEDA);

        return ($numero < 0 && self::sinCerosFinales($texto, 0) !== '0' ? '-' : '').'$'.$texto;
    }

    /**
     * Convierte el valor a número; los valores nulos, vacíos o no numéricos valen cero.
     */
    private static function numero(string|int|float|null $valor): float
    {
        return is_numeric($valor) ? (float) $valor : 0.0;
    }

    /**
     * Quita los ceros finales de la parte decimal conservando al menos
     * `$decimalesMinimos` decimales; sin decimales, quita también el punto.
     * Normaliza `'-0'` a `'0'`.
     */
    private static function sinCerosFinales(string $texto, int $decimalesMinimos): string
    {
        if (! str_contains($texto, '.')) {
            return $texto === '-0' ? '0' : $texto;
        }

        [$enteros, $decimales] = explode('.', $texto, 2);
        $decimales = rtrim($decimales, '0');

        if (strlen($decimales) < $decimalesMinimos) {
            $decimales = str_pad($decimales, $decimalesMinimos, '0');
        }

        $resultado = $decimales === '' ? $enteros : $enteros.'.'.$decimales;

        return preg_match('/^-0(\.0*)?$/', $resultado) === 1 ? ltrim($resultado, '-') : $resultado;
    }
}
