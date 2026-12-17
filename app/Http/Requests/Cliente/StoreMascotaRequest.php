<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\Portal\MascotaRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida el alta de una mascota desde el portal de clientes con las mismas
 * reglas que el personal (`MascotaRequest::reglas()`) más la ficha propia en
 * la que se registra. Que la ficha sea de la cuenta lo comprueba el servicio.
 *
 * El cliente no escribe `observaciones` (campo interno del personal): no se
 * valida ni se incluye en los datos aunque llegue en la petición.
 */
class StoreMascotaRequest extends MascotaRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = self::reglas();
        unset($reglas['observaciones']);

        return [
            ...$reglas,
            'propietario_id' => ['required', 'integer', 'min:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...self::mensajes(),
            'propietario_id.required' => 'Selecciona una de tus fichas de propietario.',
            'propietario_id.integer' => 'Selecciona una de tus fichas de propietario.',
            'propietario_id.min' => 'Selecciona una de tus fichas de propietario.',
        ];
    }

    /**
     * Datos de la mascota validados, sin `observaciones`.
     *
     * @return array<string, mixed>
     */
    public function datosMascota(): array
    {
        $datos = parent::datosMascota();
        unset($datos['observaciones']);

        return $datos;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['propietario_id' => 'ficha de propietario'];
    }
}
