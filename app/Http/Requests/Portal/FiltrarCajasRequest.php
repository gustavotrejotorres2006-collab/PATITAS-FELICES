<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida los filtros del historial de cajas: usuario (solo lo aplica el
 * Administrador) y rango de fechas de apertura (`Y-m-d`, ambos opcionales;
 * `hasta` no puede ser anterior a `desde`).
 */
class FiltrarCajasRequest extends FormRequest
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
            'usuario_id' => ['nullable', 'integer', 'min:1'],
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
     * Filtros validados para `CajaService::historial()`.
     *
     * @return array{usuario_id: ?int, desde: ?CarbonImmutable, hasta: ?CarbonImmutable}
     */
    public function filtros(): array
    {
        $usuarioId = $this->validated('usuario_id');

        return [
            'usuario_id' => filled($usuarioId) ? (int) $usuarioId : null,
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
