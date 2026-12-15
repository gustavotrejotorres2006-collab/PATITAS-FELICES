<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Password;

/**
 * Valida el registro propio de una cuenta de cliente con correo y contraseña.
 *
 * El correo se normaliza (minúsculas y sin espacios) antes de validar; si ya
 * está registrado lo rechaza `RegistroClienteService` con un mensaje genérico,
 * sin una regla `unique` que revele el tipo de cuenta existente.
 */
class RegistroClienteRequest extends FormRequest
{
    /**
     * Las rutas de registro solo admiten invitados (middleware `guest`).
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Regla de contraseña robusta de las cuentas de cliente: la regla por
     * defecto de la aplicación (12 a 72 caracteres) con letras mayúsculas y
     * minúsculas y números. En producción también se rechazan las contraseñas
     * filtradas en brechas públicas (consulta anónima por k-anonimato a
     * Have I Been Pwned; si el servicio no responde, la regla no bloquea).
     */
    public static function reglaContrasena(): Password
    {
        $regla = Password::defaults()->letters()->mixedCase()->numbers();

        return app()->isProduction() ? $regla->uncompromised() : $regla;
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');
        $nombre = $this->input('name');

        $this->merge([
            'email' => is_string($email) ? mb_strtolower(trim($email)) : $email,
            'name' => is_string($nombre) ? trim($nombre) : $nombre,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:255'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'password' => ['required', 'string', 'confirmed', self::reglaContrasena()],
            'acepta_privacidad' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => 'nombre',
            'email' => 'correo electrónico',
            'password' => 'contraseña',
            'acepta_privacidad' => 'aviso de privacidad',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'acepta_privacidad.accepted' => 'Debes aceptar el aviso de privacidad y los términos y condiciones.',
        ];
    }

    /**
     * @return array{name: string, email: string, password: string}
     */
    public function datosCuenta(): array
    {
        return $this->safe()->only(['name', 'email', 'password']);
    }
}
