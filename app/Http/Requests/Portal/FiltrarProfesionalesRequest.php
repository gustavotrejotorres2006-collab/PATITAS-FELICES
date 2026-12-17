<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\Especialidad;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de profesionales: búsqueda por nombre, cédula o teléfono, especialidad y estado.
 */
class FiltrarProfesionalesRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'especialidad_id' => ['nullable', 'integer', Rule::exists('especialidades', 'id')],
            'estado' => ['nullable', Rule::in(['activo', 'inactivo'])],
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
            'recientes' => 'Más recientes',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'especialidad_id' => ['Especialidad', fn (mixed $valor): ?string => Especialidad::query()->whereKey((int) $valor)->value('nombre')],
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst((string) $valor)],
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function convertirFiltros(array $filtros): array
    {
        $filtros['especialidad_id'] = $filtros['especialidad_id'] === null ? null : (int) $filtros['especialidad_id'];

        return $filtros;
    }
}
