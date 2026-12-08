<?php

namespace App\Http\Requests\Portal;

use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la activación o desactivación de una cuenta del personal.
 */
class CambiarEstadoUsuarioRequest extends FormRequest
{
    /**
     * `RoleMiddleware` exige el rol Administrador en la ruta; además, el
     * actor debe poder gestionar la cuenta (`User::puedeGestionarCuenta()`).
     */
    public function authorize(): bool
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User && (bool) $this->user()?->puedeGestionarCuenta($usuario);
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
            'estado.required' => 'Indica el nuevo estado de la cuenta.',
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
