<?php

namespace App\Http\Requests\Portal;

use App\Models\Servicio;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Database\Query\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de un servicio desde el portal.
 *
 * - `codigo` se normaliza a mayúsculas y sin espacios, y es único también
 *   frente a los servicios eliminados (la columna es única en la tabla).
 * - `categoria_id` debe ser una categoría activa, salvo que sea la categoría
 *   actual del servicio editado (se conserva aunque se haya desactivado).
 * - `requiere_atencion` no se expone: lo fija la base de datos en el alta y
 *   no se modifica desde el portal.
 */
class ServicioRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Normaliza el código antes de validarlo: mayúsculas y sin espacios.
     */
    protected function prepareForValidation(): void
    {
        $codigo = $this->input('codigo');

        if (is_string($codigo)) {
            $this->merge([
                'codigo' => mb_strtoupper((string) preg_replace('/\s+/u', '', $codigo)),
            ]);
        }
    }

    /**
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $servicio = $this->servicioActual();
        $categoriaActualId = $servicio?->categoria_id;

        return [
            'codigo' => [
                'required',
                'string',
                'max:50',
                Rule::unique('servicios', 'codigo')->ignore($servicio),
            ],
            'nombre' => ['required', 'string', 'max:255'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'categoria_id' => [
                'nullable',
                'integer',
                Rule::exists('categorias_servicio', 'id')->where(
                    fn (Builder $query) => $query
                        ->where('activo', true)
                        ->when($categoriaActualId !== null, fn (Builder $query) => $query->orWhere('id', $categoriaActualId)),
                ),
            ],
            'duracion_minutos' => ['required', 'integer', 'between:5,480', 'multiple_of:5'],
            'precio' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'codigo.required' => 'El código del servicio es obligatorio.',
            'codigo.unique' => 'Ya existe un servicio con ese código (incluidos los dados de baja).',
            'nombre.required' => 'El nombre del servicio es obligatorio.',
            'categoria_id.exists' => 'La categoría seleccionada no existe o está inactiva.',
            'duracion_minutos.required' => 'Indica la duración del servicio en minutos.',
            'duracion_minutos.integer' => 'La duración debe ser un número entero de minutos, sin decimales.',
            'duracion_minutos.between' => 'La duración debe estar entre 5 y 480 minutos (8 horas).',
            'duracion_minutos.multiple_of' => 'La duración debe ser múltiplo de 5 minutos (por ejemplo, 15, 30 o 45).',
            'precio.required' => 'Indica el precio del servicio; usa 0 si no tiene costo.',
            'precio.numeric' => 'El precio debe ser un número, sin el signo de pesos ni separadores de miles.',
            'precio.min' => 'El precio no puede ser negativo.',
            'precio.max' => 'El precio no puede ser mayor que $99,999,999.99.',
            'precio.decimal' => 'El precio admite como máximo dos decimales.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'codigo' => 'código',
            'nombre' => 'nombre',
            'descripcion' => 'descripción',
            'categoria_id' => 'categoría',
            'duracion_minutos' => 'duración',
            'precio' => 'precio',
            'activo' => 'servicio activo',
        ];
    }

    /**
     * Datos del servicio aptos para asignación masiva. Si la casilla `activo`
     * no se envía, se conserva el estado actual (activo en el alta).
     *
     * @return array{codigo: string, nombre: string, descripcion: ?string, categoria_id: ?int, duracion_minutos: int, precio: string, activo: bool}
     */
    public function datosServicio(): array
    {
        $datos = $this->validated();
        $categoriaId = $datos['categoria_id'] ?? null;

        return [
            'codigo' => (string) $datos['codigo'],
            'nombre' => (string) $datos['nombre'],
            'descripcion' => $datos['descripcion'] ?? null,
            'categoria_id' => $categoriaId === null ? null : (int) $categoriaId,
            'duracion_minutos' => (int) $datos['duracion_minutos'],
            'precio' => (string) $datos['precio'],
            'activo' => $this->boolean('activo', $this->servicioActual()?->activo ?? true),
        ];
    }

    /**
     * Servicio de la ruta en una edición; `null` en el alta.
     */
    private function servicioActual(): ?Servicio
    {
        $servicio = $this->route('servicio');

        return $servicio instanceof Servicio ? $servicio : null;
    }
}
