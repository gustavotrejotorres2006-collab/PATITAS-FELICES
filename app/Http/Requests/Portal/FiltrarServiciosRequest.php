<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\CategoriaServicio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del catálogo de servicios: búsqueda por código o nombre, categoría y estado (todos, activos, inactivos).
 */
class FiltrarServiciosRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'categoria_id' => ['nullable', 'integer', Rule::exists('categorias_servicio', 'id')],
            'estado' => ['nullable', Rule::in(['todos', 'activos', 'inactivos'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [
            'nombre' => 'Nombre (A-Z)',
            'precio_asc' => 'Precio: menor a mayor',
            'precio_desc' => 'Precio: mayor a menor',
            'recientes' => 'Más recientes',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'categoria_id' => ['Categoría', fn (mixed $valor): ?string => CategoriaServicio::query()->whereKey((int) $valor)->value('nombre')],
            'estado' => ['Estado', fn (mixed $valor): ?string => $valor === 'todos' ? null : ucfirst((string) $valor)],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function convertirFiltros(array $filtros): array
    {
        $filtros['categoria_id'] = $filtros['categoria_id'] === null ? null : (int) $filtros['categoria_id'];

        return $filtros;
    }
}
