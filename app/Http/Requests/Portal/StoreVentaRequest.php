<?php

namespace App\Http\Requests\Portal;

use App\Services\CajaService;
use App\Services\VentaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el registro de una venta.
 *
 * - Los importes de la venta NO se reciben: `precio`, `precio_unitario`,
 *   `subtotal`, `total` y `descuento` se rechazan (`prohibited`) en la raíz, y
 *   cada línea solo admite sus claves (`array:producto_id,cantidad` y
 *   `array:servicio_id,cantidad`), de modo que un precio inyectado en una
 *   línea también se rechaza. Los precios los toma `VentaService` de la base.
 * - Líneas de producto (`productos[]`): producto distinto y cantidad mayor que
 *   cero con hasta tres decimales (la unidad base es texto libre, por lo que
 *   no se puede exigir un entero por unidad). Líneas de servicio
 *   (`servicios[]`): servicio distinto y cantidad entera de 1 a 99.
 * - En total, entre 1 y `VentaService::MAX_LINEAS` líneas.
 * - Pagos (`pagos[]`, 1 a 4): método distinto entre efectivo, tarjeta,
 *   transferencia y anticipo, y monto mayor que cero con hasta dos decimales.
 *   El monto de anticipo se reemplaza con el importe persistido de la cita.
 * - Las filas sin producto, servicio o monto se descartan y se renumeran antes de
 *   validar, para que los errores `productos.N.*` coincidan con las filas.
 *
 * Que exista la caja abierta, que los productos sean vendibles, la relación
 * entre propietario, cita y atención y que los pagos sumen el total los
 * comprueba `VentaService::registrar()` dentro de su transacción.
 */
class StoreVentaRequest extends FormRequest
{
    /**
     * Máximo de pagos por venta (uno por método).
     */
    public const MAX_PAGOS = 4;

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Descarta las filas vacías de productos, servicios y pagos.
     */
    protected function prepareForValidation(): void
    {
        $filtrar = fn (string $campo, array $claves): mixed => is_array($this->input($campo))
            ? array_values(array_filter(
                $this->input($campo),
                fn (mixed $fila): bool => ! is_array($fila) || collect($claves)->contains(fn (string $clave): bool => filled($fila[$clave] ?? null)),
            ))
            : $this->input($campo);

        $this->merge([
            'productos' => $filtrar('productos', ['producto_id']) ?? [],
            'servicios' => $filtrar('servicios', ['servicio_id']) ?? [],
            'pagos' => $filtrar('pagos', ['monto']) ?? [],
        ]);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'precio' => ['prohibited'],
            'precio_unitario' => ['prohibited'],
            'subtotal' => ['prohibited'],
            'total' => ['prohibited'],
            'descuento' => ['prohibited'],
            'propietario_id' => ['nullable', 'integer', 'min:1'],
            'cita_id' => ['nullable', 'integer', 'min:1'],
            'atencion_id' => ['nullable', 'integer', 'min:1'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
            'productos' => ['array', 'max:'.VentaService::MAX_LINEAS],
            'productos.*' => ['array:producto_id,cantidad'],
            'productos.*.producto_id' => ['required', 'integer', 'min:1', 'distinct'],
            'productos.*.cantidad' => ['required', 'numeric', 'decimal:0,3', 'gt:0', 'max:'.VentaService::CANTIDAD_MAXIMA],
            'servicios' => ['array', 'max:'.VentaService::MAX_LINEAS],
            'servicios.*' => ['array:servicio_id,cantidad'],
            'servicios.*.servicio_id' => ['required', 'integer', 'min:1', 'distinct'],
            'servicios.*.cantidad' => ['required', 'integer', 'min:1', 'max:99'],
            'pagos' => ['required', 'array', 'min:1', 'max:'.self::MAX_PAGOS],
            'pagos.*' => ['array:metodo,monto'],
            'pagos.*.metodo' => ['required', 'string', 'distinct', Rule::in(VentaService::METODOS_PAGO)],
            'pagos.*.monto' => ['required', 'numeric', 'decimal:0,2', 'gt:0', 'max:'.CajaService::MONTO_MAXIMO],
        ];
    }

    /**
     * Exige al menos una línea y no más de `VentaService::MAX_LINEAS` en total.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $lineas = count((array) $this->input('productos', [])) + count((array) $this->input('servicios', []));

                if ($lineas === 0) {
                    $validator->errors()->add('productos', 'Agrega al menos un producto o un servicio.');
                } elseif ($lineas > VentaService::MAX_LINEAS) {
                    $validator->errors()->add('productos', 'Una venta admite como máximo '.VentaService::MAX_LINEAS.' líneas.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prohibited' => 'Los importes de la venta los calcula el sistema; no se aceptan desde el formulario.',
            'productos.*.array' => 'La línea de producto :position contiene datos no admitidos.',
            'servicios.*.array' => 'La línea de servicio :position contiene datos no admitidos.',
            'pagos.*.array' => 'El pago :position contiene datos no admitidos.',
            'productos.*.producto_id.required' => 'Selecciona el producto de la línea :position.',
            'productos.*.producto_id.distinct' => 'El producto de la línea :position está repetido.',
            'productos.*.cantidad.gt' => 'La cantidad de la línea :position debe ser mayor que cero.',
            'servicios.*.servicio_id.required' => 'Selecciona el servicio de la línea :position.',
            'servicios.*.servicio_id.distinct' => 'El servicio de la línea :position está repetido.',
            'pagos.required' => 'Registra al menos un pago.',
            'pagos.*.metodo.distinct' => 'Cada método de pago debe usarse una sola vez.',
            'pagos.*.monto.gt' => 'El monto del pago :position debe ser mayor que cero.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'propietario_id' => 'propietario',
            'cita_id' => 'cita',
            'atencion_id' => 'atención',
            'observaciones' => 'observaciones',
            'productos.*.producto_id' => 'producto',
            'productos.*.cantidad' => 'cantidad',
            'servicios.*.servicio_id' => 'servicio',
            'servicios.*.cantidad' => 'cantidad',
            'pagos.*.metodo' => 'método de pago',
            'pagos.*.monto' => 'monto del pago',
        ];
    }

    /**
     * Datos validados para `VentaService::registrar()`.
     *
     * @return array{propietario_id: ?int, cita_id: ?int, atencion_id: ?int, observaciones: ?string, productos: list<array{producto_id: int, cantidad: string}>, servicios: list<array{servicio_id: int, cantidad: int}>, pagos: list<array{metodo: string, monto: string}>}
     */
    public function datosVenta(): array
    {
        $entero = fn (string $campo): ?int => filled($this->validated($campo)) ? (int) $this->validated($campo) : null;

        return [
            'propietario_id' => $entero('propietario_id'),
            'cita_id' => $entero('cita_id'),
            'atencion_id' => $entero('atencion_id'),
            'observaciones' => $this->validated('observaciones'),
            'productos' => array_values(array_map(fn (array $linea): array => [
                'producto_id' => (int) $linea['producto_id'],
                'cantidad' => (string) $linea['cantidad'],
            ], $this->validated('productos', []))),
            'servicios' => array_values(array_map(fn (array $linea): array => [
                'servicio_id' => (int) $linea['servicio_id'],
                'cantidad' => (int) $linea['cantidad'],
            ], $this->validated('servicios', []))),
            'pagos' => array_values(array_map(fn (array $pago): array => [
                'metodo' => (string) $pago['metodo'],
                'monto' => (string) $pago['monto'],
            ], $this->validated('pagos', []))),
        ];
    }
}
