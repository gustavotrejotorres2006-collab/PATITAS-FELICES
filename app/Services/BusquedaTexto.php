<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Búsqueda de texto reutilizable para los listados.
 *
 * - Insensible a mayúsculas y acentos: el término se normaliza (minúsculas,
 *   ASCII) y la columna también. En MariaDB/MySQL lo resuelve la colación
 *   `utf8mb4_unicode_ci`; en SQLite se usa la función `pf_normalizar`, que
 *   registra `AppServiceProvider` al abrir la conexión.
 * - El término se divide en palabras (máximo `MAX_PALABRAS`): cada palabra debe
 *   aparecer en alguna de las columnas (Y entre palabras, O entre columnas).
 * - Los comodines `%` y `_` y la barra invertida se escapan (`ESCAPE '\'`), de
 *   modo que el término se busca literalmente; los valores van siempre como
 *   bindings.
 * - Las columnas las define el código, nunca la petición, y se validan contra
 *   un patrón de identificador para descartar SQL arbitrario.
 */
class BusquedaTexto
{
    /**
     * Longitud máxima del término que se admite en los listados.
     */
    public const LONGITUD_MAXIMA = 100;

    /**
     * Palabras del término que se toman en cuenta; el resto se ignora.
     */
    public const MAX_PALABRAS = 5;

    /**
     * Nombre de la función SQLite que normaliza el texto de una columna.
     */
    public const FUNCION_SQLITE = 'pf_normalizar';

    /**
     * Normaliza un texto para compararlo: ASCII, minúsculas y espacios simples.
     */
    public static function normalizar(?string $texto): string
    {
        if ($texto === null || $texto === '') {
            return '';
        }

        $texto = Str::lower(Str::ascii($texto));

        return trim((string) preg_replace('/\s+/', ' ', $texto));
    }

    /**
     * Palabras normalizadas del término, sin repetir y limitadas.
     *
     * @return list<string>
     */
    public static function palabras(?string $termino): array
    {
        $normalizado = self::normalizar(Str::limit((string) $termino, self::LONGITUD_MAXIMA, ''));

        if ($normalizado === '') {
            return [];
        }

        return array_slice(array_values(array_unique(explode(' ', $normalizado))), 0, self::MAX_PALABRAS);
    }

    /**
     * Escapa `\`, `%` y `_` para usar el texto como literal en un patrón LIKE.
     */
    public static function escaparLike(string $texto): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
    }

    /**
     * Aplica la búsqueda a la consulta. Las columnas son nombres calificados
     * (`tabla.columna`); una clave de texto con un arreglo indica una relación
     * (`'propietarios' => ['propietarios.nombre']`) que se busca con `whereHas`,
     * y su arreglo admite la clave `'__restriccion'` con un closure que acota la
     * relación (por ejemplo, solo vínculos activos).
     *
     * @param  array<int|string, string|array<int|string, string|\Closure>>  $columnas
     */
    public static function aplicar(Builder $query, array $columnas, ?string $termino): Builder
    {
        $palabras = self::palabras($termino);

        if ($palabras === []) {
            return $query;
        }

        foreach ($palabras as $palabra) {
            $patron = '%'.self::escaparLike($palabra).'%';

            $query->where(function (Builder $grupo) use ($columnas, $patron): void {
                self::agregarColumnas($grupo, $columnas, $patron);
            });
        }

        return $query;
    }

    /**
     * Agrega al grupo una condición O por columna o relación.
     *
     * @param  array<int|string, string|array<int|string, string|\Closure>>  $columnas
     */
    private static function agregarColumnas(Builder $grupo, array $columnas, string $patron): void
    {
        foreach ($columnas as $clave => $columna) {
            if (is_array($columna)) {
                $restriccion = $columna['__restriccion'] ?? null;
                unset($columna['__restriccion']);

                $grupo->orWhereHas((string) $clave, function (Builder $relacion) use ($columna, $patron, $restriccion): void {
                    if ($restriccion instanceof \Closure) {
                        $restriccion($relacion);
                    }

                    $relacion->where(fn (Builder $interno) => self::agregarColumnas($interno, $columna, $patron));
                });

                continue;
            }

            $grupo->orWhereRaw(self::expresion($grupo, $columna).' LIKE ? ESCAPE ?', [$patron, '\\']);
        }
    }

    /**
     * Expresión SQL de la columna normalizada según el motor de la conexión,
     * para comparar con un patrón construido con `normalizar()` y
     * `escaparLike()` (por ejemplo, al ordenar por relevancia).
     */
    public static function expresion(Builder $query, string $columna): string
    {
        if (preg_match('/^[a-z_][a-z0-9_]*(\.[a-z_][a-z0-9_]*)?$/', $columna) !== 1) {
            throw new InvalidArgumentException("Columna de búsqueda no válida: {$columna}");
        }

        $gramatica = $query->getQuery()->getGrammar();
        $envuelta = $gramatica->wrap($columna);

        return $query->getConnection()->getDriverName() === 'sqlite'
            ? self::FUNCION_SQLITE."({$envuelta})"
            : $envuelta;
    }
}
