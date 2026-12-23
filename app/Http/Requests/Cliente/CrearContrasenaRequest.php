<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\Auth\RegistroClienteRequest;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Primera contraseña de una cuenta creada con Google.
 */
class CrearContrasenaRequest extends FormRequest
{
    /**
     * Solo para cuentas sin contraseña: cambiar una existente va por el correo
     * de recuperación.
     */
    public function authorize(): bool
    {
        return (bool) $this->user()?->sin_contrasena;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'confirmed', RegistroClienteRequest::reglaContrasena()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['password' => 'contraseña'];
    }
}
