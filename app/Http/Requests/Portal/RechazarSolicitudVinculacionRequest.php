<?php

namespace App\Http\Requests\Portal;

use App\Services\VinculacionPropietarioService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el rechazo de una solicitud de vinculación (motivo opcional).
 */
class RechazarSolicitudVinculacionRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo' => [
                'nullable',
                'string',
                'max:'.VinculacionPropietarioService::MAXIMO_MOTIVO_RECHAZO,
                'not_regex:'.VinculacionPropietarioService::PATRON_NUMERO_DOCUMENTO,
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.max' => 'El motivo no puede superar :max caracteres.',
            'motivo.not_regex' => 'No escribas el número completo de ningún documento en el motivo: indica solo el tipo y los últimos 4 dígitos.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['motivo' => 'motivo'];
    }
}
