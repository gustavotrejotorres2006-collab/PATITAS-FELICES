<?php

namespace App\Http\Requests\Portal;

use App\Models\Cita;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la consulta de horarios disponibles del formulario de nueva cita.
 *
 * Aplica a `profesional_id`, `servicios` y `mascota_id` las mismas
 * restricciones de existencia y estado que `StoreCitaRequest`.
 * `excluir_cita_id` (opcional) identifica la cita abierta (pendiente o
 * confirmada) que se reprograma, para que sus propios horarios no se
 * consideren ocupados; el servicio solo la excluye si es del profesional o de
 * la mascota consultados.
 */
class HorariosDisponiblesRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la consulta.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'profesional_id' => [
                'required',
                'integer',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'servicios' => ['required', 'array', 'min:1', 'max:20'],
            'servicios.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('servicios', 'id')
                    ->where('activo', true)
                    ->whereNull('deleted_at'),
            ],
            'mascota_id' => [
                'nullable',
                'integer',
                Rule::exists('mascotas', 'id')
                    ->where('estado', 'activo')
                    ->whereNull('deleted_at'),
            ],
            'excluir_cita_id' => [
                'nullable',
                'integer',
                Rule::exists('citas', 'id')->whereIn('estado', Cita::ESTADOS_ABIERTOS),
            ],
        ];
    }

    /**
     * Mensajes de validación en español.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'profesional_id.required' => 'Selecciona un profesional.',
            'profesional_id.integer' => 'El profesional seleccionado no es válido.',
            'profesional_id.exists' => 'El profesional seleccionado no existe o está inactivo.',
            'fecha.required' => 'Indica la fecha de la cita.',
            'fecha.date_format' => 'La fecha debe tener el formato AAAA-MM-DD.',
            'fecha.after_or_equal' => 'La fecha de la cita debe ser hoy o posterior.',
            'servicios.required' => 'Selecciona al menos un servicio.',
            'servicios.array' => 'Selecciona al menos un servicio.',
            'servicios.min' => 'Selecciona al menos un servicio.',
            'servicios.max' => 'Selecciona como máximo 20 servicios.',
            'servicios.*.required' => 'Uno de los servicios seleccionados no es válido.',
            'servicios.*.integer' => 'Uno de los servicios seleccionados no es válido.',
            'servicios.*.distinct' => 'No repitas servicios en la selección.',
            'servicios.*.exists' => 'Uno o más servicios no existen o están inactivos.',
            'mascota_id.integer' => 'La mascota seleccionada no es válida.',
            'mascota_id.exists' => 'La mascota seleccionada no existe o está inactiva.',
            'excluir_cita_id.integer' => 'La cita a reprogramar no es válida.',
            'excluir_cita_id.exists' => 'La cita a reprogramar no existe o ya no está pendiente ni confirmada.',
        ];
    }

    /**
     * Devuelve los datos validados normalizados para `CitaService::horariosDisponibles()`.
     *
     * @return array{profesional_id: int, fecha: CarbonImmutable, servicios: list<int>, mascota_id: ?int, excluir_cita_id: ?int}
     */
    public function datosConsulta(): array
    {
        $datos = $this->validated();

        return [
            'profesional_id' => (int) $datos['profesional_id'],
            'fecha' => CarbonImmutable::createFromFormat('!Y-m-d', $datos['fecha']),
            'servicios' => array_map('intval', array_values($datos['servicios'])),
            'mascota_id' => isset($datos['mascota_id']) ? (int) $datos['mascota_id'] : null,
            'excluir_cita_id' => isset($datos['excluir_cita_id']) ? (int) $datos['excluir_cita_id'] : null,
        ];
    }
}
