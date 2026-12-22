<?php

namespace App\Http\Requests\Portal;

use App\Services\CajaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la apertura del turno de caja: fondo inicial numérico, no negativo,
 * con como máximo dos decimales y no mayor que `CajaService::MONTO_MAXIMO`.
 *
 * `destino` = `venta` indica que se abrió desde «Cobrar una venta».
 *
 * Que el usuario no tenga ya una caja abierta lo comprueba
 * `CajaService::abrir()` dentro de su transacción.
 */
class AbrirCajaRequest extends FormRequest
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
            'monto_inicial' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.CajaService::MONTO_MAXIMO],
            'destino' => ['nullable', Rule::in(['venta'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'monto_inicial' => 'fondo inicial',
        ];
    }
}
