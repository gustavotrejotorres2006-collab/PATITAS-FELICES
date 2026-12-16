<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\Proveedor;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Filtros del listado de compras: búsqueda por folio, folio del proveedor o
 * nombre del proveedor; proveedor y rango de fechas (`Y-m-d`, `hasta` no
 * anterior a `desde`); orden y paginación.
 */
class FiltrarComprasRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'proveedor_id' => ['nullable', 'integer', 'min:1'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [
            'recientes' => 'Más recientes',
            'antiguas' => 'Más antiguas',
            'total_desc' => 'Mayor total',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'proveedor_id' => ['Proveedor', fn (mixed $valor): ?string => Proveedor::withTrashed()->whereKey((int) $valor)->value('nombre')],
            'desde' => 'Desde',
            'hasta' => 'Hasta',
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
            'proveedor_id' => $filtros['proveedor_id'] === null ? null : (int) $filtros['proveedor_id'],
            'desde' => $this->fecha($filtros['desde']),
            'hasta' => $this->fecha($filtros['hasta']),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la fecha inicial.',
        ];
    }

    /**
     * Convierte una fecha validada (`Y-m-d`) al inicio del día.
     */
    private function fecha(mixed $valor): ?CarbonImmutable
    {
        return filled($valor) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $valor) : null;
    }
}
