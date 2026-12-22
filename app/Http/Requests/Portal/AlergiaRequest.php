<?php

namespace App\Http\Requests\Portal;

use App\Models\Alergia;
use App\Models\Atencion;
use App\Models\Profesional;
use App\Services\ClinicaService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el registro de una alergia desde el expediente de una atención.
 *
 * Las reglas de estado (atención abierta, alergia duplicada) las aplica
 * `ClinicaService::registrarAlergia()` dentro de su transacción.
 */
class AlergiaRequest extends FormRequest
{
    /**
     * Bolsa de errores del formulario de alergias, para no mezclarlos con los
     * del formulario de notas de la misma pantalla.
     *
     * @var string
     */
    protected $errorBag = ClinicaService::BOLSA_ALERGIA;

    /**
     * Ante un error de validación se vuelve al expediente de la atención.
     */
    protected function getRedirectUrl(): string
    {
        return route('portal.atenciones.show', $this->route('atencion'));
    }

    /**
     * Autoriza antes de validar, para no revelar con errores de validación la
     * existencia de atenciones ajenas: exige un profesional activo (403) y que
     * sea el responsable de la atención (404), igual que `AtencionController`.
     */
    public function authorize(): bool
    {
        $profesional = $this->user()->profesional;
        abort_unless($profesional instanceof Profesional && $profesional->estado === 'activo', 403, Profesional::MENSAJE_SIN_FICHA_ACTIVA);

        $atencion = $this->route('atencion');
        abort_unless($atencion instanceof Atencion && $atencion->profesional_id === $profesional->id, 404);

        return true;
    }

    /**
     * Reglas de validación de la alergia.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'sustancia' => ['required', 'string', 'max:255'],
            'reaccion' => ['nullable', 'string', 'max:2000'],
            'severidad' => ['nullable', 'string', Rule::in(Alergia::SEVERIDADES)],
            'observaciones' => ['nullable', 'string', 'max:2000'],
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
            'sustancia.required' => 'Indica la sustancia o el alérgeno.',
            'sustancia.max' => 'La sustancia no puede superar 255 caracteres.',
            'reaccion.max' => 'La reacción no puede superar 2000 caracteres.',
            'severidad.in' => 'Selecciona una severidad válida.',
            'observaciones.max' => 'Las observaciones no pueden superar 2000 caracteres.',
        ];
    }

    /**
     * Datos validados de la alergia.
     *
     * @return array{sustancia: string, reaccion: ?string, severidad: ?string, observaciones: ?string}
     */
    public function datosAlergia(): array
    {
        return [
            'sustancia' => trim((string) $this->validated('sustancia')),
            'reaccion' => $this->validated('reaccion'),
            'severidad' => $this->validated('severidad'),
            'observaciones' => $this->validated('observaciones'),
        ];
    }
}
