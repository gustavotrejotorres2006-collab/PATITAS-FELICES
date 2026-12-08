<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida los filtros del listado de compras: proveedor y rango de fechas
 * (`Y-m-d`, ambos opcionales; `hasta` no puede ser anterior a `desde`).
 *
 * El proveedor solo debe ser un entero positivo: se admite filtrar por
 * proveedores inactivos o eliminados para consultar su historial.
 */
class FiltrarComprasRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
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
    public function messages(): array
    {
        return [
            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la fecha inicial.',
        ];
    }

    /**
     * Filtros validados para `CompraService::listar()`.
     *
     * @return array{proveedor_id: ?int, desde: ?CarbonImmutable, hasta: ?CarbonImmutable}
     */
    public function filtros(): array
    {
        $proveedorId = $this->validated('proveedor_id');

        return [
            'proveedor_id' => filled($proveedorId) ? (int) $proveedorId : null,
            'desde' => $this->fecha('desde'),
            'hasta' => $this->fecha('hasta'),
        ];
    }

    /**
     * Convierte el campo validado en una fecha al inicio del día.
     */
    private function fecha(string $campo): ?CarbonImmutable
    {
        $valor = $this->validated($campo);

        return filled($valor) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $valor) : null;
    }
}
