<?php

namespace App\Http\Requests;

use App\Services\BusquedaTexto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Base de los Form Requests de listados con búsqueda, filtros, orden y
 * paginación. Cada listado declara sus filtros (`reglasFiltros()`), sus órdenes
 * (`ordenes()`) y cómo se leen sus chips; esta base valida los parámetros
 * comunes y arma el contexto que reciben las vistas (`contextoVista()`).
 *
 * Parámetros comunes de la consulta: `buscar` (texto, máx. 100), `orden` (una
 * clave de `ordenes()`), `por_pagina` (uno de `porPaginaPermitidos()`) y `page`.
 * Un valor no admitido responde con error de validación, nunca amplía lo que
 * la consulta devuelve: la autorización por rol se aplica en el servicio.
 */
abstract class FiltrarListadoRequest extends FormRequest
{
    /**
     * Página más alta que se admite; evita desplazamientos absurdos.
     */
    public const PAGINA_MAXIMA = 10000;

    /**
     * La autorización por rol la aplica el middleware de la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'buscar' => ['nullable', 'string', 'max:'.BusquedaTexto::LONGITUD_MAXIMA],
            'orden' => ['nullable', 'string', Rule::in(array_keys(static::ordenes()))],
            'por_pagina' => ['nullable', 'integer', Rule::in(static::porPaginaPermitidos())],
            'page' => ['nullable', 'integer', 'min:1', 'max:'.self::PAGINA_MAXIMA],
            ...$this->reglasFiltros(),
        ];
    }

    /**
     * Ante un filtro no válido regresa a la misma lista sin los parámetros
     * rechazados (y en la página 1), con el mensaje de error; así no se vuelve
     * a la página anterior ni se puede entrar en un ciclo de redirecciones.
     */
    protected function failedValidation(Validator $validator): void
    {
        $invalidos = collect($validator->errors()->keys())
            ->map(fn (string $campo): string => Str::before($campo, '.'))
            ->unique()
            ->values()
            ->all();

        $this->redirect = $this->fullUrlWithoutQuery([...$invalidos, 'page']);

        parent::failedValidation($validator);
    }

    /**
     * Reglas de los filtros propios del listado.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    abstract protected function reglasFiltros(): array;

    /**
     * Órdenes admitidos (clave => etiqueta); el primero es el predeterminado.
     *
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [];
    }

    /**
     * Tamaños de página admitidos; el primero es el predeterminado.
     *
     * @return list<int>
     */
    public static function porPaginaPermitidos(): array
    {
        return [15, 30, 50];
    }

    /**
     * Término de búsqueda sin espacios sobrantes ('' si no hay).
     */
    public function termino(): string
    {
        return trim((string) $this->validated('buscar', ''));
    }

    /**
     * Orden elegido o el predeterminado (null si el listado no ofrece órdenes).
     */
    public function orden(): ?string
    {
        $orden = $this->validated('orden');

        return filled($orden) ? (string) $orden : (array_key_first(static::ordenes()) ?? null);
    }

    public function porPagina(): int
    {
        $porPagina = $this->validated('por_pagina');

        return filled($porPagina) ? (int) $porPagina : static::porPaginaPermitidos()[0];
    }

    /**
     * Filtros validados para el listado: los comunes (`buscar`, `orden`,
     * `por_pagina`) y los propios, convertidos por `convertirFiltros()`.
     *
     * @return array<string, mixed>
     */
    public function filtros(): array
    {
        $propios = [];

        foreach (array_keys($this->reglasFiltros()) as $campo) {
            if (! str_contains($campo, '.')) {
                $valor = $this->validated($campo);
                $propios[$campo] = blank($valor) ? null : $valor;
            }
        }

        return [
            'buscar' => $this->termino(),
            'orden' => $this->orden(),
            'por_pagina' => $this->porPagina(),
            ...$this->convertirFiltros($propios),
        ];
    }

    /**
     * Convierte los filtros propios a sus tipos (enteros, fechas, booleanos).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function convertirFiltros(array $filtros): array
    {
        return $filtros;
    }

    /**
     * Etiquetas de los filtros para los chips: campo => etiqueta o
     * [etiqueta, callable que traduce el valor a texto legible].
     *
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [];
    }

    /**
     * Chips de los filtros activos, cada uno con la URL que lo quita
     * (conservando el resto de la consulta y volviendo a la página 1).
     *
     * @return list<array{campo: string, etiqueta: string, valor: string, url_quitar: string}>
     */
    public function chips(): array
    {
        $definiciones = ['buscar' => 'Búsqueda', ...$this->etiquetasChips()];
        $chips = [];

        foreach ($definiciones as $campo => $definicion) {
            $valor = $this->validated($campo);

            if (blank($valor) || $valor === false) {
                continue;
            }

            [$etiqueta, $formatear] = is_array($definicion) ? $definicion : [$definicion, null];
            $legible = $formatear !== null ? $formatear($valor) : (is_bool($valor) ? 'Sí' : (string) $valor);

            if (blank($legible)) {
                continue;
            }

            $chips[] = [
                'campo' => $campo,
                'etiqueta' => $etiqueta,
                'valor' => (string) $legible,
                'url_quitar' => $this->fullUrlWithoutQuery([$campo, 'page']),
            ];
        }

        return $chips;
    }

    /**
     * Variables comunes que reciben las vistas de listados.
     *
     * @return array{filtros: array<string, mixed>, chips: list<array{campo: string, etiqueta: string, valor: string, url_quitar: string}>, ordenes: array<string, string>, orden: ?string, porPagina: int, opcionesPorPagina: list<int>, urlLimpiar: string}
     */
    public function contextoVista(): array
    {
        $filtros = collect($this->validated())->except(['page'])->filter(fn (mixed $valor): bool => filled($valor))->all();

        return [
            'filtros' => $filtros,
            'chips' => $this->chips(),
            'ordenes' => static::ordenes(),
            'orden' => $this->orden(),
            'porPagina' => $this->porPagina(),
            'opcionesPorPagina' => static::porPaginaPermitidos(),
            'urlLimpiar' => $this->url(),
        ];
    }
}
