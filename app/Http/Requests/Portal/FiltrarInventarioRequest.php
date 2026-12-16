<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\CategoriaProducto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de productos del inventario: búsqueda por código, código
 * de barras o nombre; categoría, estado, estado de existencias (sin
 * existencias, bajo el mínimo o disponible) y publicación en la tienda.
 */
class FiltrarInventarioRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias_productos', 'id')],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
            'existencias' => ['nullable', Rule::in(array_keys(self::EXISTENCIAS))],
            'tienda' => ['nullable', Rule::in(['publicado', 'no_publicado'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [
            'nombre' => 'Nombre (A-Z)',
            'nombre_desc' => 'Nombre (Z-A)',
            'existencias_asc' => 'Menos existencias',
            'existencias_desc' => 'Más existencias',
            'recientes' => 'Más recientes',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'categoria_id' => ['Categoría', fn (mixed $valor): ?string => CategoriaProducto::query()->whereKey((int) $valor)->value('nombre')],
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst((string) $valor)],
            'existencias' => ['Existencias', fn (mixed $valor): ?string => self::EXISTENCIAS[$valor] ?? null],
            'tienda' => ['Tienda', fn (mixed $valor): string => $valor === 'publicado' ? 'Publicado' : 'No publicado'],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function convertirFiltros(array $filtros): array
    {
        return [
            ...$filtros,
            'categoria_id' => $filtros['categoria_id'] === null ? null : (int) $filtros['categoria_id'],
        ];
    }

    /**
     * Estados de existencias que admite el filtro (clave => etiqueta).
     */
    public const EXISTENCIAS = [
        'sin_existencias' => 'Sin existencias',
        'bajo_minimo' => 'Bajo el mínimo',
        'disponible' => 'Disponible',
    ];
}
