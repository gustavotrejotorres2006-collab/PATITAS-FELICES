<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida los filtros del listado de expedientes clínicos del veterinario.
 *
 * - `mascota` busca por nombre o código de la mascota; `propietario`, por
 *   nombre o apellido. Ambos se tratan como texto literal (sin comodines).
 * - `desde` y `hasta` son días completos (AAAA-MM-DD) sobre `fecha_atencion`;
 *   `hasta` no puede ser anterior a `desde`.
 * - `estado` admite `todas`, `abierta` o `cerrada` (por defecto `todas`).
 */
class BuscarExpedientesRequest extends FormRequest
{
    /**
     * Valores admitidos del filtro `estado`.
     */
    public const ESTADOS = ['todas', 'abierta', 'cerrada'];

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta y la del
     * profesional activo, el controlador.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la consulta.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mascota' => ['nullable', 'string', 'max:100'],
            'propietario' => ['nullable', 'string', 'max:100'],
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'estado' => ['nullable', Rule::in(self::ESTADOS)],
        ];
    }

    /**
     * Mensajes de validación en español.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mascota.string' => 'La búsqueda por mascota no es válida.',
            'mascota.max' => 'La búsqueda por mascota admite como máximo 100 caracteres.',
            'propietario.string' => 'La búsqueda por propietario no es válida.',
            'propietario.max' => 'La búsqueda por propietario admite como máximo 100 caracteres.',
            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la fecha inicial.',
            'estado.in' => 'El estado seleccionado no es válido.',
        ];
    }

    /**
     * Filtros validados y normalizados: textos recortados (cadena vacía si no
     * se envían) y fechas al inicio del día indicado.
     *
     * @return array{mascota: string, propietario: string, desde: ?CarbonImmutable, hasta: ?CarbonImmutable, estado: string}
     */
    public function filtros(): array
    {
        $datos = $this->validated();

        return [
            'mascota' => trim((string) ($datos['mascota'] ?? '')),
            'propietario' => trim((string) ($datos['propietario'] ?? '')),
            'desde' => $this->fecha($datos['desde'] ?? null),
            'hasta' => $this->fecha($datos['hasta'] ?? null),
            'estado' => (string) ($datos['estado'] ?? 'todas'),
        ];
    }

    /**
     * Convierte una fecha AAAA-MM-DD validada en el inicio de ese día.
     */
    private function fecha(?string $valor): ?CarbonImmutable
    {
        return $valor === null ? null : CarbonImmutable::createFromFormat('!Y-m-d', $valor);
    }
}
