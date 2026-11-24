<?php

namespace App\Http\Requests\Portal;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de un propietario desde el
 * portal. En el alta el teléfono es obligatorio; en la edición sigue siendo
 * opcional para no bloquear registros antiguos que no lo tienen.
 */
class PropietarioRequest extends FormRequest
{
    /**
     * Número mínimo de dígitos que debe contener un teléfono.
     */
    public const MINIMO_DIGITOS_TELEFONO = 7;

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...self::reglas('', $this->isMethod('POST')),
            'volver_a_cita' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Reglas reutilizables de los datos de un propietario. El prefijo permite
     * validarlos anidados dentro de otro formulario (p. ej. `propietario_nuevo.`).
     *
     * @return array<string, array<mixed>>
     */
    public static function reglas(string $prefijo = '', bool $esAlta = true): array
    {
        return [
            "{$prefijo}nombre" => ['required', 'string', 'max:255'],
            "{$prefijo}apellido" => ['nullable', 'string', 'max:255'],
            "{$prefijo}telefono" => [
                $esAlta ? 'required' : 'nullable',
                'string',
                'max:50',
                'regex:/^[0-9 +()\-.]{7,50}$/',
                self::reglaMinimoDigitos(),
            ],
            "{$prefijo}email" => ['nullable', 'email', 'max:255'],
            "{$prefijo}direccion" => ['nullable', 'string', $esAlta ? 'max:500' : 'max:2000'],
            "{$prefijo}confirmar_posible_duplicado" => ['nullable', 'boolean'],
        ];
    }

    /**
     * Mensajes reutilizables para las reglas de `reglas()`.
     *
     * @return array<string, string>
     */
    public static function mensajes(string $prefijo = ''): array
    {
        return [
            "{$prefijo}nombre.required" => 'El nombre del propietario es obligatorio.',
            "{$prefijo}telefono.required" => 'El teléfono es obligatorio para registrar un propietario nuevo.',
            "{$prefijo}telefono.regex" => 'El teléfono solo puede contener dígitos, espacios y los signos + ( ) - . (entre 7 y 50 caracteres).',
            "{$prefijo}email.email" => 'Ingresa un correo electrónico válido.',
        ];
    }

    /**
     * Nombres legibles de los campos para los mensajes de validación.
     *
     * @return array<string, string>
     */
    public static function atributos(string $prefijo = ''): array
    {
        return [
            "{$prefijo}nombre" => 'nombre',
            "{$prefijo}apellido" => 'apellido',
            "{$prefijo}telefono" => 'teléfono',
            "{$prefijo}email" => 'correo electrónico',
            "{$prefijo}direccion" => 'dirección',
            "{$prefijo}confirmar_posible_duplicado" => 'confirmación de posible duplicado',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return self::mensajes();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...self::atributos(),
            'volver_a_cita' => 'volver a la cita',
        ];
    }

    /**
     * Datos del propietario aptos para asignación masiva: excluye los campos
     * de control del formulario; `user_id`, `codigo` y `estado` los fija el servidor.
     *
     * @return array{nombre: string, apellido?: ?string, telefono?: ?string, email?: ?string, direccion?: ?string}
     */
    public function datosPropietario(): array
    {
        return $this->safe()->only(['nombre', 'apellido', 'telefono', 'email', 'direccion']);
    }

    /**
     * Regla que exige un mínimo de dígitos en el teléfono, ignorando los
     * separadores permitidos.
     */
    private static function reglaMinimoDigitos(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }

            if (strlen((string) preg_replace('/\D/', '', $value)) < self::MINIMO_DIGITOS_TELEFONO) {
                $fail('El teléfono debe contener al menos '.self::MINIMO_DIGITOS_TELEFONO.' dígitos.');
            }
        };
    }
}
