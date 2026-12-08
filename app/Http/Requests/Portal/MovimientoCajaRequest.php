<?php

namespace App\Http\Requests\Portal;

use App\Models\Caja;
use App\Services\CajaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida un ingreso o un retiro manual de caja.
 *
 * - Autoriza antes de validar, para no revelar con errores de validación la
 *   existencia de cajas ajenas: una caja que el usuario no puede operar
 *   responde 404 (igual que `CajaController`).
 * - Solo el Administrador puede solicitar un retiro: para cualquier otro rol
 *   la petición se rechaza con 403 antes de validar.
 * - El monto es numérico, mayor que cero, con como máximo dos decimales y no
 *   mayor que `CajaService::MONTO_MAXIMO`; el concepto es obligatorio y corto.
 *
 * El estado de la caja y el efectivo disponible los comprueba
 * `CajaService::registrarMovimiento()` sobre la fila bloqueada.
 */
class MovimientoCajaRequest extends FormRequest
{
    /**
     * Bolsa de errores del formulario de movimientos.
     *
     * @var string
     */
    protected $errorBag = 'movimiento';

    public function authorize(CajaService $cajaService): bool
    {
        $caja = $this->route('caja');
        abort_unless($caja instanceof Caja && $cajaService->puedeAcceder($this->user(), $caja), 404);

        return $this->input('tipo') !== CajaService::MOVIMIENTO_RETIRO
            || (bool) $this->user()?->esAdministrador();
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tipo' => ['required', 'string', Rule::in(CajaService::TIPOS_MOVIMIENTO)],
            'monto' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CajaService::MONTO_MAXIMO],
            'concepto' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monto.gt' => 'El monto debe ser mayor que cero.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'tipo' => 'tipo de movimiento',
            'monto' => 'monto',
            'concepto' => 'concepto',
        ];
    }
}
