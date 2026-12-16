<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de propietarios: búsqueda por código, nombre, apellido, teléfono o correo y estado.
 */
class FiltrarPropietariosRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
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
            'codigo' => 'Código',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst((string) $valor)],
        ];
    }
}
