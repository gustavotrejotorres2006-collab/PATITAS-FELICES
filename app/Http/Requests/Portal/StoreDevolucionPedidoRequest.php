<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida la devolución de un pedido en línea ya entregado: las mismas reglas
 * que la devolución de mostrador más `clave`, el UUID del formulario que
 * impide registrar dos veces el mismo envío.
 */
class StoreDevolucionPedidoRequest extends StoreDevolucionRequest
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
        return [...parent::rules(), 'clave' => ['required', 'uuid']];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'clave.required' => 'Vuelve a abrir el formulario de devolución.',
            'clave.uuid' => 'Vuelve a abrir el formulario de devolución.',
        ];
    }
}
