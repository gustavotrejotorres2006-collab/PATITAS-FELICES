<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la confirmación de la fusión (irreversible) de un propietario duplicado.
 */
class FusionarPropietarioRequest extends FormRequest
{
    /**
     * Palabra que debe escribirse para confirmar la fusión.
     */
    public const PALABRA_CONFIRMACION = 'FUSIONAR';

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normaliza la palabra de confirmación (sin espacios en los extremos y en
     * mayúsculas) antes de validarla.
     */
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('palabra_confirmacion'))) {
            $this->merge([
                'palabra_confirmacion' => mb_strtoupper(trim($this->input('palabra_confirmacion'))),
            ]);
        }
    }

    /**
     * Reglas de validación de la petición.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'confirmacion' => ['accepted'],
            'palabra_confirmacion' => ['required', 'string', 'in:'.self::PALABRA_CONFIRMACION],
            'huella' => ['required', 'string', 'size:40'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'confirmacion.accepted' => 'Confirma que entiendes que la fusión no se puede deshacer.',
            'palabra_confirmacion.required' => 'Escribe '.self::PALABRA_CONFIRMACION.' para confirmar la fusión.',
            'palabra_confirmacion.string' => 'Escribe '.self::PALABRA_CONFIRMACION.' para confirmar la fusión.',
            'palabra_confirmacion.in' => 'Escribe '.self::PALABRA_CONFIRMACION.' para confirmar la fusión.',
            'huella.required' => 'Falta la referencia de la vista previa; vuelve a abrirla.',
            'huella.string' => 'La referencia de la vista previa no es válida; vuelve a abrirla.',
            'huella.size' => 'La referencia de la vista previa no es válida; vuelve a abrirla.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'confirmacion' => 'confirmación',
            'palabra_confirmacion' => 'palabra de confirmación',
            'huella' => 'referencia de la vista previa',
        ];
    }
}
