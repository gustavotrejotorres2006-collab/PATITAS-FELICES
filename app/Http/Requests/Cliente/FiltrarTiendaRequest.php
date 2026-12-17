<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\CategoriaProducto;
use App\Models\Especie;
use App\Models\Marca;
use App\Models\Producto;
use App\Services\FormatoNumero;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del catálogo de la tienda del cliente: búsqueda por texto,
 * categoría (`categoria`, slug de una raíz o subcategoría), especie de destino
 * (`especie`, clave), marca (`marca`, slug), etapa de vida (`etapa`), tamaño de
 * mascota (`tamano`), rango de precio (`precio_min`, `precio_max`), solo productos con
 * existencia disponible (`disponible=1`) y orden (relevancia, precio,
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
            'categoria' => ['nullable', 'string', 'max:120', Rule::exists('categorias_productos', 'slug')->where('activo', true)],
            'especie' => ['nullable', 'string', 'max:40', Rule::exists('especies', 'clave')->where('activo', true)],
            'marca' => ['nullable', 'string', 'max:120', Rule::exists('marcas', 'slug')->where('activo', true)],
            'etapa' => ['nullable', Rule::in(Producto::ETAPAS_VIDA)],
            'tamano' => ['nullable', Rule::in(Producto::TAMANOS_MASCOTA)],
            'precio_min' => ['nullable', 'numeric', 'min:0', 'max:'.self::PRECIO_MAXIMO],
            'precio_max' => [
                'nullable',
                'numeric',
                'min:0',
                'max:'.self::PRECIO_MAXIMO,
                Rule::when(is_numeric($this->input('precio_min')), ['gte:precio_min']),
            ],
            'disponible' => ['nullable', 'boolean'],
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
            'categoria' => ['Categoría', fn (mixed $valor): ?string => CategoriaProducto::query()->where('slug', (string) $valor)->value('nombre')],
            'especie' => ['Para', fn (mixed $valor): ?string => Especie::query()->where('clave', (string) $valor)->value('nombre')],
            'marca' => ['Marca', fn (mixed $valor): ?string => Marca::query()->where('slug', (string) $valor)->value('nombre')],
            'etapa' => ['Etapa', fn (mixed $valor): ?string => Producto::ETIQUETAS_ETAPAS_VIDA[$valor] ?? null],
            'tamano' => ['Tamaño', fn (mixed $valor): ?string => Producto::ETIQUETAS_TAMANOS_MASCOTA[$valor] ?? null],
            'precio_min' => ['Desde', fn (mixed $valor): string => FormatoNumero::moneda((string) $valor)],
            'precio_max' => ['Hasta', fn (mixed $valor): string => FormatoNumero::moneda((string) $valor)],
            'disponible' => ['Disponibilidad', fn (mixed $valor): ?string => filter_var($valor, FILTER_VALIDATE_BOOLEAN) ? 'Solo disponibles' : null],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array{categoria: ?string, especie: ?string, marca: ?string, etapa: ?string, tamano: ?string, precio_min: ?string, precio_max: ?string, disponible: bool}
     */
    protected function convertirFiltros(array $filtros): array
    {
        return [
            'categoria' => $filtros['categoria'],
            'especie' => $filtros['especie'],
            'marca' => $filtros['marca'],
            'etapa' => $filtros['etapa'],
            'tamano' => $filtros['tamano'],
            'precio_min' => $filtros['precio_min'] === null ? null : number_format((float) $filtros['precio_min'], 2, '.', ''),
            'precio_max' => $filtros['precio_max'] === null ? null : number_format((float) $filtros['precio_max'], 2, '.', ''),
            'disponible' => filter_var($filtros['disponible'], FILTER_VALIDATE_BOOLEAN),
        ];
    }
}
