<?php

namespace App\Http\Requests\Portal;

use App\Http\Requests\FiltrarListadoRequest;
use App\Models\Profesional;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * Filtros de la agenda de citas del personal: día (`fecha`) o periodo
 * (`anteriores`, `sin_resolver`; por omisión, desde hoy), búsqueda por folio,
 * mascota o propietario, estado y profesional. El orden lo fija la agenda.
 */
class FiltrarCitasRequest extends FiltrarListadoRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function reglasFiltros(): array
    {
        return [
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'periodo' => ['nullable', Rule::in(['anteriores', 'sin_resolver'])],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
            'profesional_id' => ['nullable', 'integer', Rule::exists('profesionales', 'id')],
        ];
    }

    /**
     * @return array<string, string>
     */
    public static function ordenes(): array
    {
        return [

        ];
    }

    /**
     * @return array<string, string|array{0: string, 1: callable(mixed): ?string}>
     */
    protected function etiquetasChips(): array
    {
        return [
            'fecha' => 'Día',
            'periodo' => ['Periodo', fn (mixed $valor): string => $valor === 'anteriores' ? 'Anteriores' : 'Sin resolver'],
            'estado' => ['Estado', fn (mixed $valor): string => ucfirst(str_replace('_', ' ', (string) $valor))],
            'profesional_id' => ['Profesional', fn (mixed $valor): ?string => $this->nombreProfesional((int) $valor)],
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
            'profesional_id' => $filtros['profesional_id'] === null ? null : (int) $filtros['profesional_id'],
        ];
    }

    /**
     * Estados de cita que admite el filtro.
     */
    public const ESTADOS = ['pendiente', 'confirmada', 'completada', 'cancelada', 'no_asistio', 'expirada'];

    /**
     * Nombre completo del profesional para el chip del filtro.
     */
    private function nombreProfesional(int $profesionalId): ?string
    {
        $profesional = Profesional::query()->whereKey($profesionalId)->first(['id', 'nombre', 'apellido']);

        return $profesional === null ? null : trim("{$profesional->nombre} {$profesional->apellido}");
    }
}
