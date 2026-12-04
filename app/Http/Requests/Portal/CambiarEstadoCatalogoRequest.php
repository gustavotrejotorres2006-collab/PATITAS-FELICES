<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la activación o desactivación de un registro de catálogo del
 * inventario (productos y proveedores), que usan `estado` activo/inactivo.
 */
class CambiarEstadoCatalogoRequest extends FormRequest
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
            'estado' => ['required', Rule::in(['activo', 'inactivo'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'estado.required' => 'Indica el nuevo estado.',
            'estado.in' => 'El estado debe ser activo o inactivo.',
        ];
    }

    /**
     * Estado validado.
     *
     * @return 'activo'|'inactivo'
     */
    public function estado(): string
    {
        return $this->validated('estado') === 'inactivo' ? 'inactivo' : 'activo';
    }
}
