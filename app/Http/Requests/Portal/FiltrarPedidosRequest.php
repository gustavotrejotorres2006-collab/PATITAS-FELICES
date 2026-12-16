<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\Pedido;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros del listado de pedidos de la tienda para el personal: búsqueda por
 * folio o cliente, estado y rango de fechas de creación; orden y paginación.
 */
class FiltrarPedidosRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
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
            'prioridad' => 'Por atender primero',
            'recientes' => 'Más recientes',
            'antiguos' => 'Más antiguos',
            'total_desc' => 'Mayor total',
        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst(str_replace('_', ' ', (string) $valor))],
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
            'desde' => $this->fecha($filtros['desde']),
            'hasta' => $this->fecha($filtros['hasta']),
        ];
    }

    /**
     * Estados de pedido que admite el filtro.
     */
    public const ESTADOS = [
        Pedido::ESTADO_PENDIENTE_PAGO,
        Pedido::ESTADO_PAGADO,
        Pedido::ESTADO_LISTO_PARA_RECOGER,
        Pedido::ESTADO_ENTREGADO,
        Pedido::ESTADO_CANCELADO,
        Pedido::ESTADO_REEMBOLSADO,
    ];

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
