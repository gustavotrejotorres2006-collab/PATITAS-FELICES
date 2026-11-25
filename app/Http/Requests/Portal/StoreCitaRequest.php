<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * Valida el registro de una cita desde la agenda del portal.
 *
 * Admite dos modos para el propietario (`propietario_modo`: `existente` o
 * `nuevo`) y dos para la mascota (`mascota_modo`: `existente` o `nueva`).
 * Si no llegan, ambos se consideran `existente`. Un propietario nuevo exige
 * registrar también una mascota nueva.
 */
class StoreCitaRequest extends FormRequest
{
    /**
     * Prefijo de los campos del propietario nuevo.
     */
    private const PREFIJO_PROPIETARIO = 'propietario_nuevo.';

    /**
     * Prefijo de los campos de la mascota nueva.
     */
    private const PREFIJO_MASCOTA = 'mascota_nueva.';

    /**
     * Campos del propietario nuevo aptos para asignación masiva.
     */
    private const CAMPOS_PROPIETARIO = ['nombre', 'apellido', 'telefono', 'email', 'direccion'];

    /**
     * Campos de la mascota nueva aptos para asignación masiva (sin `esterilizado`).
     */
    private const CAMPOS_MASCOTA = ['nombre', 'especie', 'raza', 'sexo', 'fecha_nacimiento', 'color', 'microchip', 'observaciones'];

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Fija los modos por defecto cuando el formulario no los envía.
     */
    protected function prepareForValidation(): void
    {
        $this->mergeIfMissing([
            'propietario_modo' => 'existente',
            'mascota_modo' => 'existente',
        ]);
    }

    /**
     * Reglas de validación de la cita según los modos elegidos.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'propietario_modo' => ['required', 'string', Rule::in(['existente', 'nuevo'])],
            'mascota_modo' => ['required', 'string', Rule::in(['existente', 'nueva']), $this->reglaMascotaDePropietarioNuevo()],
            'confirmar_posible_duplicado' => ['nullable', 'boolean'],
            ...($this->propietarioEsNuevo()
                ? [
                    'propietario_nuevo' => ['required', 'array'],
                    ...PropietarioRequest::reglas(self::PREFIJO_PROPIETARIO, true),
                ]
                : [
                    'propietario_id' => [
                        'required',
                        'integer',
                        Rule::exists('propietarios', 'id')->where('estado', 'activo'),
                    ],
                ]),
            ...($this->mascotaEsNueva()
                ? [
                    'mascota_nueva' => ['required', 'array'],
                    ...MascotaRequest::reglas(self::PREFIJO_MASCOTA),
                ]
                : [
                    'mascota_id' => [
                        'required',
                        'integer',
                        Rule::exists('mascotas', 'id')
                            ->where('estado', 'activo')
                            ->whereNull('deleted_at'),
                    ],
                ]),
            'profesional_id' => [
                'required',
                'integer',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'servicios' => ['required', 'array', 'min:1', 'max:20'],
            'servicios.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('servicios', 'id')
                    ->where('activo', true)
                    ->whereNull('deleted_at'),
            ],
            'inicio' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:now'],
            'urgente' => ['nullable', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:2000'],
            'observaciones' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * Mensajes personalizados de validación.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...PropietarioRequest::mensajes(self::PREFIJO_PROPIETARIO),
            ...MascotaRequest::mensajes(self::PREFIJO_MASCOTA),
            'propietario_modo.in' => 'Indica si el propietario es existente o nuevo.',
            'mascota_modo.in' => 'Indica si la mascota es existente o nueva.',
            'inicio.after_or_equal' => 'La fecha y hora de la cita deben ser actuales o futuras.',
            'servicios.required' => 'Selecciona al menos un servicio.',
            'servicios.min' => 'Selecciona al menos un servicio.',
            'servicios.max' => 'Selecciona como máximo 20 servicios.',
        ];
    }

    /**
     * Nombres legibles de los campos anidados del propietario nuevo.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            ...PropietarioRequest::atributos(self::PREFIJO_PROPIETARIO),
            'confirmar_posible_duplicado' => 'confirmación de posible duplicado',
        ];
    }

    /**
     * Indica si la petición registra un propietario nuevo.
     */
    public function propietarioEsNuevo(): bool
    {
        return $this->input('propietario_modo') === 'nuevo';
    }

    /**
     * Indica si la petición registra una mascota nueva.
     */
    public function mascotaEsNueva(): bool
    {
        return $this->input('mascota_modo') === 'nueva';
    }

    /**
     * Devuelve los datos validados normalizados para `RegistroCitaService`.
     *
     * - `propietario_id` solo viene informado en modo `existente`;
     *   `propietario_nuevo` solo en modo `nuevo`.
     * - `mascota_id` solo viene informado en modo `existente`;
     *   `mascota_nueva` solo en modo `nueva` (con `esterilizado` booleano).
     *
     * @return array{propietario_modo: 'existente'|'nuevo', propietario_id: ?int, propietario_nuevo: ?array{nombre: string, apellido?: ?string, telefono: string, email?: ?string, direccion?: ?string}, mascota_modo: 'existente'|'nueva', mascota_id: ?int, mascota_nueva: ?array<string, mixed>, profesional_id: int, servicios: list<int>, inicio: CarbonImmutable, urgente: bool, motivo: ?string, observaciones: ?string}
     */
    public function datosCita(): array
    {
        $datos = $this->validated();
        $propietarioEsNuevo = $this->propietarioEsNuevo();
        $mascotaEsNueva = $this->mascotaEsNueva();

        return [
            'propietario_modo' => $propietarioEsNuevo ? 'nuevo' : 'existente',
            'propietario_id' => $propietarioEsNuevo ? null : (int) $datos['propietario_id'],
            'propietario_nuevo' => $propietarioEsNuevo
                ? Arr::only($datos['propietario_nuevo'], self::CAMPOS_PROPIETARIO)
                : null,
            'mascota_modo' => $mascotaEsNueva ? 'nueva' : 'existente',
            'mascota_id' => $mascotaEsNueva ? null : (int) $datos['mascota_id'],
            'mascota_nueva' => $mascotaEsNueva
                ? [
                    ...Arr::only($datos['mascota_nueva'], self::CAMPOS_MASCOTA),
                    'esterilizado' => $this->boolean('mascota_nueva.esterilizado'),
                ]
                : null,
            'profesional_id' => (int) $datos['profesional_id'],
            'servicios' => array_map('intval', array_values($datos['servicios'])),
            'inicio' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $datos['inicio']),
            'urgente' => (bool) ($datos['urgente'] ?? false),
            'motivo' => $datos['motivo'] ?? null,
            'observaciones' => $datos['observaciones'] ?? null,
        ];
    }

    /**
     * Regla que impide combinar un propietario nuevo con una mascota existente.
     */
    private function reglaMascotaDePropietarioNuevo(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($this->propietarioEsNuevo() && $value !== 'nueva') {
                $fail('Un propietario nuevo necesita registrar también su mascota.');
            }
        };
    }
}
