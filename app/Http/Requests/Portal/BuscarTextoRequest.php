<?php

namespace App\Http\Requests\Portal;

use App\Services\BusquedaTexto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el término de búsqueda (`?buscar=`) de los listados sencillos y,
 * opcionalmente, una fecha exacta (`?fecha=Y-m-d`).
 */
class BuscarTextoRequest extends FormRequest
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
            'buscar' => ['nullable', 'string', 'max:'.BusquedaTexto::LONGITUD_MAXIMA],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'buscar.max' => 'La búsqueda admite como máximo '.BusquedaTexto::LONGITUD_MAXIMA.' caracteres.',
            'fecha.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
        ];
    }

    /**
     * Término de búsqueda validado, sin espacios sobrantes.
     */
    public function termino(): string
    {
        return trim((string) $this->validated('buscar'));
    }

    /**
     * Fecha validada (`Y-m-d`) o `null`.
     */
    public function fecha(): ?string
    {
        $fecha = $this->validated('fecha');

        return filled($fecha) ? (string) $fecha : null;
    }
}
