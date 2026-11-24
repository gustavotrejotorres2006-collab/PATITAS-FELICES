<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el registro de una cita desde la agenda del portal.
 */
class StoreCitaRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la cita.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'propietario_id' => [
                'required',
                'integer',
                Rule::exists('propietarios', 'id')->where('estado', 'activo'),
            ],
            'mascota_id' => [
                'required',
                'integer',
                Rule::exists('mascotas', 'id')
                    ->where('estado', 'activo')
                    ->whereNull('deleted_at'),
            ],
            'profesional_id' => [
                'required',
                'integer',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'servicios' => ['required', 'array', 'min:1'],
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
            'inicio.after_or_equal' => 'La fecha y hora de la cita deben ser actuales o futuras.',
            'servicios.required' => 'Selecciona al menos un servicio.',
            'servicios.min' => 'Selecciona al menos un servicio.',
        ];
    }

    /**
     * Devuelve los datos validados normalizados para `RegistroCitaService`.
     *
     * @return array{propietario_id: int, mascota_id: int, profesional_id: int, servicios: list<int>, inicio: CarbonImmutable, urgente: bool, motivo: ?string, observaciones: ?string}
     */
    public function datosCita(): array
    {
        $datos = $this->validated();

        return [
            'propietario_id' => (int) $datos['propietario_id'],
            'mascota_id' => (int) $datos['mascota_id'],
            'profesional_id' => (int) $datos['profesional_id'],
            'servicios' => array_map('intval', array_values($datos['servicios'])),
            'inicio' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $datos['inicio']),
            'urgente' => (bool) ($datos['urgente'] ?? false),
            'motivo' => $datos['motivo'] ?? null,
            'observaciones' => $datos['observaciones'] ?? null,
        ];
    }
}
