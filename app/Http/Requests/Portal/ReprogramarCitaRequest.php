<?php

namespace App\Http\Requests\Portal;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la reprogramación de una cita: nuevo inicio, profesional activo y
 * motivo opcional. Las reglas de agenda las aplica `CitaService::reschedule()`.
 */
class ReprogramarCitaRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la reprogramación.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'inicio' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:now'],
            'profesional_id' => [
                'required',
                'integer',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'motivo_reprogramacion' => ['nullable', 'string', 'max:500'],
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
            'inicio.required' => 'Indica la nueva fecha y hora de la cita.',
            'inicio.date_format' => 'La fecha y hora deben tener el formato AAAA-MM-DD HH:MM.',
            'inicio.after_or_equal' => 'La nueva fecha y hora de la cita deben ser actuales o futuras.',
            'profesional_id.required' => 'Selecciona un profesional.',
            'profesional_id.integer' => 'El profesional seleccionado no es válido.',
            'profesional_id.exists' => 'El profesional seleccionado no existe o está inactivo.',
            'motivo_reprogramacion.string' => 'El motivo de la reprogramación no es válido.',
            'motivo_reprogramacion.max' => 'El motivo de la reprogramación no puede superar 500 caracteres.',
        ];
    }

    /**
     * Devuelve los datos validados normalizados para `CitaService::reschedule()`.
     *
     * @return array{inicio: CarbonImmutable, profesional_id: int, motivo: ?string}
     */
    public function datosReprogramacion(): array
    {
        $datos = $this->validated();
        $motivo = trim((string) ($datos['motivo_reprogramacion'] ?? ''));

        return [
            'inicio' => CarbonImmutable::createFromFormat('!Y-m-d\TH:i', $datos['inicio']),
            'profesional_id' => (int) $datos['profesional_id'],
            'motivo' => $motivo !== '' ? $motivo : null,
        ];
    }
}
