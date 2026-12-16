<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\Especie;
use App\Models\Mascota;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de mascotas del personal: búsqueda por código, nombre, especie, raza o propietario activo; especie, raza y sexo.
 */
class FiltrarMascotasRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'especie' => ['nullable', Rule::in(Mascota::ESPECIES)],
            'raza' => ['nullable', 'string', 'max:60'],
            'sexo' => ['nullable', Rule::in(Mascota::SEXOS)],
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
            'especie' => ['Especie', fn (mixed $valor): string => Especie::query()->where('clave', (string) $valor)->value('nombre') ?? ucfirst((string) $valor)],
            'raza' => 'Raza',
            'sexo' => ['Sexo', fn (mixed $valor): string => ucfirst(str_replace('_', ' ', (string) $valor))],
        ];
    }
}
