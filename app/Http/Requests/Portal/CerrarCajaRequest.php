<?php

namespace App\Http\Requests\Portal;

use App\Models\Caja;
use App\Services\CajaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida el cierre del turno: efectivo contado (numérico, no negativo, con
 * como máximo dos decimales) y observaciones opcionales acotadas.
 *
 * Autoriza antes de validar: una caja que el usuario no puede operar responde
 * 404 (igual que `CajaController`). El estado de la caja lo comprueba
 * `CajaService::cerrar()` sobre la fila bloqueada.
 */
class CerrarCajaRequest extends FormRequest
{
    /**
     * El rol lo exige `RoleMiddleware` en la ruta; aquí, el acceso a la caja.
     */
    public function authorize(CajaService $cajaService): bool
    {
        $caja = $this->route('caja');
        abort_unless($caja instanceof Caja && $cajaService->puedeAcceder($this->user(), $caja), 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'monto_contado' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:'.CajaService::MONTO_MAXIMO],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'monto_contado' => 'efectivo contado',
            'observaciones' => 'observaciones',
        ];
    }
}
