<?php

namespace App\Http\Requests\Portal;

use App\Services\InventarioService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la recepción de una compra de una o varias líneas.
 *
 * - Las líneas completamente vacías (filas añadidas y no rellenadas) se
 *   descartan antes de validar y las restantes se renumeran desde 0, de modo
 *   que los errores `detalles.N.*` y `old()` coinciden con las filas mostradas.
 * - El proveedor (opcional) y los productos deben estar activos. Un mismo
 *   producto puede repetirse en varias líneas (p. ej. dos lotes distintos).
 * - Los subtotales y el total no se reciben: los calcula el servidor.
 */
class StoreCompraRequest extends FormRequest
{
    /**
     * Campos de cada línea de la compra.
     */
    private const CAMPOS_LINEA = ['producto_id', 'cantidad', 'costo_unitario', 'numero_lote', 'fecha_caducidad'];

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Descarta las líneas sin ningún dato y renumera las restantes.
     */
    protected function prepareForValidation(): void
    {
        $detalles = $this->input('detalles');

        if (! is_array($detalles)) {
            return;
        }

        $this->merge([
            'detalles' => array_values(array_filter(
                $detalles,
                fn (mixed $linea): bool => ! is_array($linea) || collect(self::CAMPOS_LINEA)
                    ->contains(fn (string $campo): bool => filled($linea[$campo] ?? null)),
            )),
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'proveedor_id' => [
                'nullable',
                'integer',
                Rule::exists('proveedores', 'id')->where('estado', 'activo')->whereNull('deleted_at'),
            ],
            'folio_proveedor' => ['nullable', 'string', 'max:100'],
            'fecha' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
            'detalles' => ['required', 'array', 'min:1', 'max:'.InventarioService::MAX_LINEAS_COMPRA],
            'detalles.*' => ['array:'.implode(',', self::CAMPOS_LINEA)],
            'detalles.*.producto_id' => [
                'required',
                'integer',
                Rule::exists('productos', 'id')->where('estado', 'activo')->whereNull('deleted_at'),
            ],
            'detalles.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:999999999.999', 'decimal:0,3'],
            'detalles.*.costo_unitario' => ['required', 'numeric', 'min:0', 'max:99999999.9999', 'decimal:0,4'],
            'detalles.*.numero_lote' => ['nullable', 'string', 'max:255'],
            'detalles.*.fecha_caducidad' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'proveedor_id.exists' => 'El proveedor seleccionado no existe o está inactivo.',
            'detalles.required' => 'Agrega al menos una línea a la compra.',
            'detalles.min' => 'Agrega al menos una línea a la compra.',
            'detalles.max' => 'Una compra admite como máximo '.InventarioService::MAX_LINEAS_COMPRA.' líneas.',
            'detalles.*.producto_id.required' => 'Selecciona el producto de la línea :position.',
            'detalles.*.producto_id.exists' => 'El producto de la línea :position no existe o está inactivo.',
            'detalles.*.cantidad.required' => 'Indica la cantidad de la línea :position.',
            'detalles.*.cantidad.gt' => 'La cantidad de la línea :position debe ser mayor que cero.',
            'detalles.*.costo_unitario.required' => 'Indica el costo unitario de la línea :position.',
            'detalles.*.fecha_caducidad.after_or_equal' => 'La caducidad de la línea :position no puede ser anterior a hoy.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'proveedor_id' => 'proveedor',
            'folio_proveedor' => 'folio del proveedor',
            'fecha' => 'fecha',
            'observaciones' => 'observaciones',
            'detalles.*.producto_id' => 'producto',
            'detalles.*.cantidad' => 'cantidad',
            'detalles.*.costo_unitario' => 'costo unitario',
            'detalles.*.numero_lote' => 'número de lote',
            'detalles.*.fecha_caducidad' => 'fecha de caducidad',
        ];
    }

    /**
     * Datos generales de la compra.
     *
     * @return array{proveedor_id: ?int, folio_proveedor: ?string, fecha: string, observaciones: ?string}
     */
    public function datosCompra(): array
    {
        $datos = $this->validated();
        $proveedorId = $datos['proveedor_id'] ?? null;

        return [
            'proveedor_id' => $proveedorId === null ? null : (int) $proveedorId,
            'folio_proveedor' => $datos['folio_proveedor'] ?? null,
            'fecha' => (string) $datos['fecha'],
            'observaciones' => $datos['observaciones'] ?? null,
        ];
    }

    /**
     * Líneas validadas de la compra, en el orden recibido.
     *
     * @return list<array{producto_id: int, cantidad: string, costo_unitario: string, numero_lote: ?string, fecha_caducidad: ?string}>
     */
    public function lineas(): array
    {
        return array_values(array_map(fn (array $linea): array => [
            'producto_id' => (int) $linea['producto_id'],
            'cantidad' => (string) $linea['cantidad'],
            'costo_unitario' => (string) $linea['costo_unitario'],
            'numero_lote' => filled($linea['numero_lote'] ?? null) ? (string) $linea['numero_lote'] : null,
            'fecha_caducidad' => filled($linea['fecha_caducidad'] ?? null) ? (string) $linea['fecha_caducidad'] : null,
        ], $this->validated('detalles')));
    }
}
