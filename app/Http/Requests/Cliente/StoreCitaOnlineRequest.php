<?php

namespace App\Http\Requests\Cliente;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCitaOnlineRequest extends FormRequest
{
    /**
     * La autorización por rol se aplica en las rutas del portal.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la cita agendada por el cliente.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'mascota_id' => ['required', 'integer', 'min:1'],
            'profesional_id' => ['required', 'integer', 'min:1'],
            'servicios' => ['required', 'array', 'min:1'],
            'servicios.*' => ['required', 'integer', 'distinct', 'min:1'],
            'inicio' => ['required', 'date_format:Y-m-d\TH:i'],
        ];
    }

    /**
     * Datos tipados para crear la cita.
     *
     * @return array{mascota_id: int, profesional_id: int, servicios: list<int>, inicio: CarbonImmutable}
     */
    public function datosCita(): array
    {
        $datos = $this->validated();

        return [
            'mascota_id' => (int) $datos['mascota_id'],
            'profesional_id' => (int) $datos['profesional_id'],
            'servicios' => array_map('intval', $datos['servicios']),
            'inicio' => CarbonImmutable::parse($datos['inicio']),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'mascota_id.required' => 'Selecciona una de tus mascotas.',
            'profesional_id.required' => 'Selecciona un profesional.',
            'servicios.required' => 'Selecciona al menos un servicio.',
            'servicios.min' => 'Selecciona al menos un servicio.',
            'inicio.required' => 'Selecciona un horario disponible.',
            'inicio.date_format' => 'El horario seleccionado no es válido.',
        ];
    }
}
