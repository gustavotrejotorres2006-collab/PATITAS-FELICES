<?php

namespace App\Http\Requests\Portal;

use App\Models\Mascota;
use App\Rules\RazaDeEspecie;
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
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...self::reglas(),
            'volver_a_cita' => ['nullable', 'boolean'],
        ];
    }

    /**
     * Reglas reutilizables de los datos de una mascota. El prefijo permite
     * validarlos anidados dentro de otro formulario.
     *
     * @return array<string, array<mixed>>
     */
    public static function reglas(string $prefijo = ''): array
    {
        return [
            "{$prefijo}nombre" => ['required', 'string', 'max:255'],
            "{$prefijo}especie" => ['required', 'string', Rule::in(Mascota::ESPECIES)],
            "{$prefijo}raza" => ['nullable', 'string', 'max:255', new RazaDeEspecie("{$prefijo}especie")],
            "{$prefijo}sexo" => ['nullable', Rule::in(Mascota::SEXOS)],
            "{$prefijo}fecha_nacimiento" => ['nullable', 'date', 'before_or_equal:today'],
            "{$prefijo}color" => ['nullable', 'string', 'max:255'],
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
                'nombre', 'especie', 'raza', 'sexo', 'fecha_nacimiento', 'color', 'observaciones',
            ]),
            'esterilizado' => $this->boolean('esterilizado'),
        ];
    }
}
