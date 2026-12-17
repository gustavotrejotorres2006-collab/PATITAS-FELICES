<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el filtro por fechas del kardex de un producto (`Y-m-d`, ambos
 * opcionales; `hasta` no puede ser anterior a `desde`).
 */
class KardexRequest extends FormRequest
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
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'tipo' => ['nullable', 'in:entrada,salida'],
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
            'tipo.in' => 'El tipo de movimiento debe ser entrada o salida.',
        ];
    }

    /**
     * Fecha inicial validada (inicio del día) o `null`.
     */
    public function desde(): ?CarbonImmutable
    {
        return $this->fecha('desde');
    }

    /**
     * Fecha final validada (inicio del día) o `null`.
     */
    public function hasta(): ?CarbonImmutable
    {
        return $this->fecha('hasta');
    }

    /**
     * Tipo de movimiento validado (`entrada` o `salida`) o `null`.
     */
    public function tipo(): ?string
    {
        $tipo = $this->validated('tipo');

        return filled($tipo) ? (string) $tipo : null;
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
