<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el restablecimiento de la contraseña con el token del enlace, con la
 * misma regla de contraseña robusta que el registro.
 */
class RestablecerContrasenaRequest extends FormRequest
{
    /**
     * Las rutas de recuperación solo admiten invitados (middleware `guest`).
     */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'token' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'confirmed', RegistroClienteRequest::reglaContrasena()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'email' => 'correo electrónico',
            'password' => 'contraseña',
        ];
    }

    /**
     * @return array{token: string, email: string, password: string}
     */
    public function datosRestablecimiento(): array
    {
        return $this->safe()->only(['token', 'email', 'password']);
    }
}
