<?php

namespace App\Http\Requests\Portal;

use App\Models\Mascota;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta y la edición de una mascota desde el portal.
 */
class MascotaRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición actual. En la edición, el microchip
     * de la propia mascota se excluye de la regla de unicidad.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $mascota = $this->route('mascota');

        return [
            ...self::reglas('', $mascota instanceof Mascota ? $mascota : null),
            'volver_a_cita' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Reglas reutilizables de los datos de una mascota. El prefijo permite
     * validarlos anidados dentro de otro formulario.
     *
     * @return array<string, array<mixed>>
     */
    public static function reglas(string $prefijo = '', ?Mascota $ignorar = null): array
    {
        return [
            "{$prefijo}nombre" => ['required', 'string', 'max:255'],
            "{$prefijo}especie" => ['required', 'string', Rule::in(Mascota::ESPECIES)],
            "{$prefijo}raza" => ['nullable', 'string', 'max:255'],
            "{$prefijo}sexo" => ['nullable', Rule::in(Mascota::SEXOS)],
            "{$prefijo}fecha_nacimiento" => ['nullable', 'date', 'before_or_equal:today'],
            "{$prefijo}color" => ['nullable', 'string', 'max:255'],
            "{$prefijo}microchip" => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('mascotas', 'microchip')->ignore($ignorar),
            ],
            "{$prefijo}esterilizado" => ['sometimes', 'boolean'],
            "{$prefijo}observaciones" => ['nullable', 'string', 'max:5000'],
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
            "{$prefijo}nombre.required" => 'El nombre de la mascota es obligatorio.',
            "{$prefijo}especie.required" => 'Selecciona la especie de la mascota.',
            "{$prefijo}especie.in" => 'Selecciona una especie válida.',
            "{$prefijo}sexo.in" => 'Selecciona un sexo válido.',
            "{$prefijo}fecha_nacimiento.before_or_equal" => 'La fecha de nacimiento no puede ser futura.',
            "{$prefijo}microchip.unique" => 'Ya existe una mascota registrada con ese microchip.',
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
     * Datos de la mascota aptos para asignación masiva, con `esterilizado`
     * normalizado a booleano; `codigo` y `estado` los fija el servidor.
     *
     * @return array<string, mixed>
     */
    public function datosMascota(): array
    {
        return [
            ...$this->safe()->only([
                'nombre', 'especie', 'raza', 'sexo', 'fecha_nacimiento', 'color', 'microchip', 'observaciones',
            ]),
            'esterilizado' => $this->boolean('esterilizado'),
        ];
    }
}
