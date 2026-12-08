<?php

namespace App\Http\Requests\Portal;

use App\Models\Venta;
use App\Services\DevolucionService;
use App\Services\VentaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el registro de una devolución.
 *
 * - `lineas[venta_detalle_id][cantidad]`: cantidad a devolver (vacía o 0 =
 *   la línea no se devuelve). El formato por tipo de línea y el máximo
 *   pendiente los comprueba `DevolucionService` con la venta bloqueada.
 * - `lineas[venta_detalle_id][destino]`: `reingreso` o `merma` (solo
 *   productos).
 * - `motivo`: obligatorio, hasta 500 caracteres.
 * - `autorizador_id` y `autorizador_password`: obligatorios si quien registra
 *   no es Administrador; los comprueba `AutorizacionAdministradorService`.
 * - Los importes no se reciben: `monto` y `total` se rechazan.
 */
class StoreDevolucionRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta. Una
     * venta ajena responde 404 a quien no es Administrador antes de validar,
     * para no revelar su existencia con errores de validación.
     */
    public function authorize(): bool
    {
        $venta = $this->route('venta');

        abort_unless($venta instanceof Venta && app(VentaService::class)->puedeVer($this->user(), $venta), 404);

        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $requiereAutorizacion = ! $this->user()->esAdministrador();

        return [
            'monto' => ['prohibited'],
            'total' => ['prohibited'],
            'motivo' => ['required', 'string', 'max:500'],
            'lineas' => ['required', 'array', 'max:50'],
            'lineas.*' => ['array:cantidad,destino'],
            'lineas.*.cantidad' => ['nullable', 'string', 'max:10', 'regex:/^\d{1,4}(?:\.\d{1,3})?$/'],
            'lineas.*.destino' => ['nullable', Rule::in(DevolucionService::DESTINOS)],
            'autorizador_id' => [Rule::requiredIf($requiereAutorizacion), 'nullable', 'integer', 'min:1'],
            'autorizador_password' => [Rule::requiredIf($requiereAutorizacion), 'nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'Escribe el motivo de la devolución.',
            'motivo.max' => 'El motivo admite como máximo 500 caracteres.',
            'lineas.required' => 'Indica la cantidad a devolver de al menos una línea.',
            'lineas.*.cantidad.regex' => 'La cantidad debe ser un número con hasta tres decimales.',
            'lineas.*.destino.in' => 'Elige si el producto vuelve al inventario o es merma.',
            'autorizador_id.required' => 'Elige el administrador que autoriza la devolución.',
            'autorizador_password.required' => 'El administrador debe escribir su contraseña.',
        ];
    }

    /**
     * Datos validados para `DevolucionService::registrar()`.
     *
     * @return array{motivo: string, lineas: list<array{venta_detalle_id: int, cantidad: string, destino: ?string}>}
     */
    public function datosDevolucion(): array
    {
        $lineas = [];

        foreach ((array) $this->validated('lineas') as $detalleId => $linea) {
            $lineas[] = [
                'venta_detalle_id' => (int) $detalleId,
                'cantidad' => (string) ($linea['cantidad'] ?? ''),
                'destino' => $linea['destino'] ?? null,
            ];
        }

        return [
            'motivo' => (string) $this->validated('motivo'),
            'lineas' => $lineas,
        ];
    }
}
