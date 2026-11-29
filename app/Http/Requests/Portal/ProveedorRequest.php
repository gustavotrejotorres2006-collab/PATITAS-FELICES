<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la edición de los datos de contacto de un proveedor.
 *
 * `estado` no se expone: se cambia con `CambiarEstadoCatalogoRequest`.
 */
class ProveedorRequest extends FormRequest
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
            'nombre' => ['required', 'string', 'max:255'],
            'telefono' => ['nullable', 'string', 'max:50'],
            'email' => ['nullable', 'email', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre del proveedor es obligatorio.',
            'email.email' => 'Escribe un correo electrónico válido.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'telefono' => 'teléfono',
            'email' => 'correo',
            'direccion' => 'dirección',
        ];
    }

    /**
     * Datos del proveedor aptos para asignación masiva.
     *
     * @return array{nombre: string, telefono: ?string, email: ?string, direccion: ?string}
     */
    public function datosProveedor(): array
    {
        $datos = $this->validated();

        return [
            'nombre' => (string) $datos['nombre'],
            'telefono' => $datos['telefono'] ?? null,
            'email' => $datos['email'] ?? null,
            'direccion' => $datos['direccion'] ?? null,
        ];
    }
}
