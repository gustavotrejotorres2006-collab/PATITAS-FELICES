<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\User;
use App\Services\VentaService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de ventas: búsqueda por folio o cliente; usuario (solo lo
 * aplica el Administrador: `VentaService::listar()` limita al resto a sus
 * propias ventas), estado, canal y rango de fechas; orden y paginación.
 */
class FiltrarVentasRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'usuario_id' => ['nullable', 'integer', 'min:1'],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
            'canal' => ['nullable', Rule::in(self::CANALES)],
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
            'total_asc' => 'Menor total',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'usuario_id' => ['Vendedor', fn (mixed $valor): ?string => $this->user()?->esAdministrador() ? User::query()->whereKey((int) $valor)->value('name') : null],
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst(str_replace('_', ' ', (string) $valor))],
            'canal' => ['Canal', fn (mixed $valor): string => $valor === 'en_linea' ? 'En línea' : 'Mostrador'],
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
            'usuario_id' => $filtros['usuario_id'] === null ? null : (int) $filtros['usuario_id'],
            'desde' => $this->fecha($filtros['desde']),
            'hasta' => $this->fecha($filtros['hasta']),
        ];
    }

    /**
     * Estados de venta que admite el filtro.
     */
    public const ESTADOS = [VentaService::ESTADO_PAGADA, VentaService::ESTADO_DEVUELTA_PARCIAL, VentaService::ESTADO_DEVUELTA];

    /**
     * Canales de venta que admite el filtro.
     */
    public const CANALES = ['mostrador', 'en_linea'];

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
