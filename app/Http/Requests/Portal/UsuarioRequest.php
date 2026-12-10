<?php

namespace App\Http\Requests\Portal;

use App\Models\User;
use App\Rules\CorreoUsuarioDisponible;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de una cuenta del personal.
 *
 * - `email` se normaliza a minúsculas y sin espacios, y es único sin
 *   distinguir mayúsculas (ignorando la cuenta editada).
 * - `rol` admite solo los roles que el actor puede asignar; en la edición
 *   admite además el rol actual del personal (por ejemplo, un Veterinario
 *   sin profesional).
 * - `password` es obligatoria en el alta y opcional en la edición; sigue
 *   `Password::defaults()` y debe confirmarse. Para cambiarla en una
 *   edición, el actor confirma su propia contraseña (`password_actual`).
 * - En una cuenta vinculada a un profesional, `name`, `email` y `rol` están
 *   prohibidos: se administran desde la ficha del profesional.
 * - `role_id` y `estado` nunca se aceptan por asignación masiva.
 */
class UsuarioRequest extends FormRequest
{
    /**
     * `RoleMiddleware` exige el rol Administrador en la ruta; en la edición,
     * además, el actor debe poder gestionar la cuenta
     * (`User::puedeGestionarCuenta()`).
     */
    public function authorize(): bool
    {
        $usuario = $this->usuarioActual();

        return $usuario === null || (bool) $this->user()?->puedeGestionarCuenta($usuario);
    }

    /**
     * Normaliza el correo antes de validarlo: minúsculas y sin espacios en los extremos.
     */
    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        if (is_string($email)) {
            $this->merge(['email' => mb_strtolower(trim($email))]);
        }
    }

    /**
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $usuario = $this->usuarioActual();
        $password = $usuario === null
            ? ['required', 'string', 'confirmed', Password::defaults()]
            : ['nullable', 'string', 'confirmed', Password::defaults()];

        $passwordActual = $usuario === null
            ? []
            : ['password_actual' => ['nullable', 'required_with:password', 'string', 'current_password']];

        if ($this->vinculadoAProfesional()) {
            return [
                'name' => ['prohibited'],
                'email' => ['prohibited'],
                'rol' => ['prohibited'],
                'password' => $password,
                ...$passwordActual,
            ];
        }

        return [
            ...$passwordActual,
            'name' => ['required', 'string', 'max:255'],
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                new CorreoUsuarioDisponible($usuario?->id),
            ],
            'rol' => ['required', 'string', Rule::in($usuario?->rolesSeleccionables($this->user()) ?? $this->user()->rolesAsignables())],
            'password' => $password,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'El nombre es obligatorio.',
            'name.max' => 'El nombre admite como máximo 255 caracteres.',
            'email.required' => 'El correo electrónico es obligatorio.',
            'email.email' => 'Escribe un correo electrónico válido.',
            'email.max' => 'El correo electrónico admite como máximo 255 caracteres.',
            'rol.required' => 'Selecciona un rol.',
            'rol.in' => 'El rol seleccionado no se puede asignar desde aquí.',
            'password.required' => 'La contraseña es obligatoria.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
            'password.min' => 'La contraseña debe tener al menos 12 caracteres.',
            'password.max' => 'La contraseña admite como máximo 72 caracteres.',
            'password_actual.required_with' => 'Escribe tu contraseña para cambiar la de esta cuenta.',
            'password_actual.current_password' => 'Tu contraseña no es correcta.',
            'name.prohibited' => 'El nombre de una cuenta vinculada a un profesional se edita desde la ficha del profesional.',
            'email.prohibited' => 'El correo de una cuenta vinculada a un profesional se edita desde la ficha del profesional.',
            'rol.prohibited' => 'El rol de una cuenta vinculada a un profesional no se puede cambiar.',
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
            'rol' => 'rol',
            'password' => 'contraseña',
        ];
    }

    /**
     * Datos validados para `UserService`. La contraseña vacía de una edición
     * se devuelve como `null` (se conserva la actual).
     *
     * @return array{name?: string, email?: string, rol?: string, password: ?string}
     */
    public function datosUsuario(): array
    {
        $datos = $this->safe()->only(['name', 'email', 'rol']);
        $password = $this->validated('password');

        return [
            ...array_map(fn (mixed $valor): string => (string) $valor, $datos),
            'password' => $password === null || $password === '' ? null : (string) $password,
        ];
    }

    /**
     * Indica si la cuenta editada tiene un profesional vinculado.
     */
    private function vinculadoAProfesional(): bool
    {
        return $this->usuarioActual()?->profesional()->exists() ?? false;
    }

    /**
     * Cuenta de la ruta en una edición; `null` en el alta.
     */
    private function usuarioActual(): ?User
    {
        $usuario = $this->route('usuario');

        return $usuario instanceof User ? $usuario : null;
    }
}
