<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\CategoriaProducto;
use App\Services\FormatoNumero;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del catálogo de la tienda del cliente: búsqueda por texto,
 * categoría, rango de precio (`precio_min`, `precio_max`), solo productos con
 * existencia disponible (`disponibles=1`) y orden (relevancia, precio,
 * novedad). La visibilidad del catálogo la fija `TiendaService`; ningún filtro
 * la amplía.
 */
class FiltrarTiendaRequest extends FiltrarListadoRequest
{
    /**
     * Precio más alto que se admite en el rango.
     */
    public const PRECIO_MAXIMO = 1000000;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')],
            'precio_min' => ['nullable', 'numeric', 'min:0', 'max:'.self::PRECIO_MAXIMO],
            'precio_max' => ['nullable', 'numeric', 'min:0', 'max:'.self::PRECIO_MAXIMO, 'gte:precio_min'],
            'disponibles' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [
            'relevancia' => 'Más relevantes',
            'precio_asc' => 'Menor precio',
            'precio_desc' => 'Mayor precio',
            'novedad' => 'Más nuevos',
        ];
    }

    /**
     * @return list<int>
     */
    public static function porPaginaPermitidos(): array
    {
        return [12, 24, 48];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'precio_max.gte' => 'El precio máximo no puede ser menor que el mínimo.',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'categoria_id' => ['Categoría', fn (mixed $valor): ?string => CategoriaProducto::query()->whereKey((int) $valor)->value('nombre')],
            'precio_min' => ['Desde', fn (mixed $valor): string => FormatoNumero::moneda((string) $valor)],
            'precio_max' => ['Hasta', fn (mixed $valor): string => FormatoNumero::moneda((string) $valor)],
            'disponibles' => ['Disponibilidad', fn (mixed $valor): ?string => filter_var($valor, FILTER_VALIDATE_BOOLEAN) ? 'Solo disponibles' : null],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{categoria_id: ?int, precio_min: ?string, precio_max: ?string, disponibles: bool}
     */
    protected function convertirFiltros(array $filtros): array
    {
        return [
            'categoria_id' => $filtros['categoria_id'] === null ? null : (int) $filtros['categoria_id'],
            'precio_min' => $filtros['precio_min'] === null ? null : number_format((float) $filtros['precio_min'], 2, '.', ''),
            'precio_max' => $filtros['precio_max'] === null ? null : number_format((float) $filtros['precio_max'], 2, '.', ''),
            'disponibles' => filter_var($filtros['disponibles'], FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
