<?php

namespace App\Http\Requests\Portal;

use App\Services\VinculacionPropietarioService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la reversión de una vinculación entre propietario y cuenta.
 */
class RevertirVinculacionRequest extends FormRequest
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
            'motivo_reversion' => [
                'required',
                'string',
                'max:1000',
                'not_regex:'.VinculacionPropietarioService::PATRON_NUMERO_DOCUMENTO,
            ],
            'confirmacion' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo_reversion.required' => 'Indica el motivo para deshacer la vinculación.',
            'motivo_reversion.max' => 'El motivo no puede superar :max caracteres.',
            'motivo_reversion.not_regex' => 'No escribas el número completo de ningún documento en el motivo: indica solo el tipo y los últimos 4 dígitos.',
            'confirmacion.accepted' => 'Confirma que deseas deshacer la vinculación.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'motivo_reversion' => 'motivo',
            'confirmacion' => 'confirmación',
        ];
    }
}
