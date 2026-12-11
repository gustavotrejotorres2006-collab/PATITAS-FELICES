<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la activación o desactivación de una cuenta de cliente (rol
 * Propietario) desde el portal del personal.
 */
class CambiarEstadoCuentaClienteRequest extends FormRequest
{
    /**
     * `RoleMiddleware` exige el rol Administrador en la ruta; el servicio
     * vuelve a comprobarlo con la fila del actor bloqueada.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->esAdministrador();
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
            'estado.required' => 'Indica el nuevo estado de la cuenta de cliente.',
            'estado.in' => 'El estado de la cuenta debe ser activo o inactivo.',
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
