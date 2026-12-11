<?php

namespace App\Http\Requests\Cliente;

use App\Http\Requests\Portal\PropietarioRequest;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Valida el alta de la ficha propia desde el portal de clientes con las
 * mismas reglas que el alta del personal (`PropietarioRequest::reglas()`),
 * salvo el correo, que no se recibe: es siempre el de la cuenta.
 */
class AltaPropietarioRequest extends PropietarioRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación: las del alta del personal sin `email` ni la
     * confirmación de posible duplicado.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = self::reglas('', true);

        unset($reglas['email'], $reglas['confirmar_posible_duplicado']);

        return $reglas;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return self::atributos();
    }

    /**
     * Datos de la ficha que envía el cliente; el correo, el código, el estado,
     * el origen y la cuenta los fija el servidor.
     *
     * @return array{nombre: string, apellido?: ?string, telefono: string, direccion?: ?string}
     */
    public function datosFicha(): array
    {
        return $this->safe()->only(['nombre', 'apellido', 'telefono', 'direccion']);
    }
}
