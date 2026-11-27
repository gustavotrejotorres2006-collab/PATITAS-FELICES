<?php

namespace App\Http\Requests\Portal;

use App\Models\CategoriaServicio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de una categoría de servicio
 * desde el portal. El nombre es único, ignorando la categoría editada.
 */
class CategoriaServicioRequest extends FormRequest
{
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
            'nombre' => [
                'required',
                'string',
                'max:255',
                Rule::unique('categorias_servicio', 'nombre')->ignore($this->categoriaActual()),
            ],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nombre.required' => 'El nombre de la categoría es obligatorio.',
            'nombre.unique' => 'Ya existe una categoría con ese nombre.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'nombre' => 'nombre',
            'activo' => 'categoría activa',
        ];
    }

    /**
     * Datos de la categoría aptos para asignación masiva. Si la casilla
     * `activo` no se envía, se conserva el estado actual (activa en el alta).
     *
     * @return array{nombre: string, activo: bool}
     */
    public function datosCategoria(): array
    {
        return [
            'nombre' => (string) $this->validated('nombre'),
            'activo' => $this->boolean('activo', $this->categoriaActual()?->activo ?? true),
        ];
    }

    /**
     * Categoría de la ruta en una edición; `null` en el alta.
     */
    private function categoriaActual(): ?CategoriaServicio
    {
        $categoria = $this->route('categoria');

        return $categoria instanceof CategoriaServicio ? $categoria : null;
    }
}
