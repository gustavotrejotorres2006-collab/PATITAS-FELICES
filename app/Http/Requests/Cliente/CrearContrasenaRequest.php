<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\Auth\RegistroClienteRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Crea o cambia la contraseña desde «Mi cuenta». Quien ya tiene una debe
 * escribir la actual; las cuentas creadas con Google todavía no tienen.
 */
class CrearContrasenaRequest extends FormRequest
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
            'contrasena_actual' => $this->user()->sin_contrasena
                ? ['exclude']
                : ['bail', 'required', 'string', 'max:255', 'current_password'],
            'password_nueva' => ['required', 'string', 'confirmed', RegistroClienteRequest::reglaContrasena()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password_nueva' => 'contraseña nueva'];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contrasena_actual.required' => 'Escribe tu contraseña actual.',
            'contrasena_actual.current_password' => 'La contraseña actual no es correcta.',
        ];
    }
}
