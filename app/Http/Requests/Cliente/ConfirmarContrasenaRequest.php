<?php

namespace App\Http\Requests\Cliente;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Exige la contraseña actual de la cuenta con sesión iniciada para cambiar sus
 * formas de entrar (vincular o desvincular Google).
 */
class ConfirmarContrasenaRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['bail', 'required', 'string', 'max:255', 'current_password'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'password.required' => 'Escribe tu contraseña.',
            'password.current_password' => 'La contraseña no es correcta.',
        ];
    }
}
