<?php

namespace App\Http\Requests\Portal;

use App\Models\Cirugia;
use App\Models\Profesional;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la cancelación de una cirugía programada: el motivo es obligatorio
 * y queda registrado en la cirugía y en la auditoría. Las reglas de estado
 * las aplica `HospitalizacionService::cancelSurgery()`.
 */
class CancelarCirugiaRequest extends FormRequest
{
    /**
     * Bolsa de errores del formulario de cancelación en el tablero, para no
     * mezclarlos con los de otros formularios de la misma pantalla.
     *
     * @var string
     */
    protected $errorBag = 'cancelarCirugia';

    /**
     * Ante un error de validación se vuelve a la pestaña de cirugías del
     * tablero, donde está el formulario de cancelación.
     */
    protected function getRedirectUrl(): string
    {
        return route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']);
    }

    /**
     * Autoriza antes de validar, para no revelar con errores de validación
     * la existencia de cirugías ajenas: exige un profesional activo (403)
     * salvo al Administrador y que participe en la cirugía (404), con la
     * misma regla que `HospitalizacionController::ensureSurgeryAccess()`.
     */
    public function authorize(): bool
    {
        $usuario = $this->user();

        if ($usuario->esAdministrador()) {
            return true;
        }

        $profesional = $usuario->profesional;
        abort_unless($profesional instanceof Profesional && $profesional->estado === 'activo', 403, Profesional::MENSAJE_SIN_FICHA_ACTIVA);

        $cirugia = $this->route('cirugia');
        abort_if($cirugia instanceof Cirugia && ! $cirugia->involucraA($profesional), 404);

        return true;
    }

    /**
     * Reglas de validación de la cancelación.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'motivo_cancelacion' => ['required', 'string', 'max:1000'],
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
            'motivo_cancelacion.required' => 'Indica el motivo de la cancelación de la cirugía.',
            'motivo_cancelacion.string' => 'El motivo de la cancelación no es válido.',
            'motivo_cancelacion.max' => 'El motivo de la cancelación no puede superar 1000 caracteres.',
        ];
    }

    /**
     * Motivo de la cancelación sin espacios sobrantes.
     */
    public function motivo(): string
    {
        return trim((string) $this->validated('motivo_cancelacion'));
    }
}
