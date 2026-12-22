<?php

namespace App\Http\Requests\Portal;

use App\Models\Cirugia;
use App\Models\Profesional;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la programación de una cirugía (`portal.cirugias.store`) y su
 * reprogramación (`portal.cirugias.reprogramar.update`).
 *
 * Ambas comparten quirófano, profesionales, horario, duración y la
 * reconfirmación del consentimiento. Solo la programación recibe la atención,
 * el propietario y las observaciones: al reprogramar se conservan los de la
 * cirugía. Las reglas de agenda (jornada, bloqueos, separación quirúrgica y
 * citas) las aplica `HospitalizacionService`.
 */
class ProgramacionCirugiaRequest extends FormRequest
{
    /**
     * Autoriza antes de validar, para no revelar con errores de validación
     * la existencia de cirugías ajenas: el rol lo aplica `RoleMiddleware`;
     * aquí se exige un profesional activo (403) salvo al Administrador y, al
     * reprogramar, que el profesional participe en la cirugía (404), con la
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
     * Reglas de validación de la programación o reprogramación.
     *
     * El quirófano debe existir, ser de tipo quirófano y estar activo; su
     * estado actual (disponible, ocupado o en limpieza) no impide reservarlo
     * a futuro porque la ocupación se controla por solape de horarios.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $reglas = [
            'espacio_id' => [
                'required',
                'integer',
                Rule::exists('espacios_clinicos', 'id')
                    ->where('tipo', 'quirofano')
                    ->where('activo', true),
            ],
            'cirujano_id' => [
                'required',
                'integer',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'anestesiologo_id' => [
                'required',
                'integer',
                'different:cirujano_id',
                Rule::exists('profesionales', 'id')->where('estado', 'activo'),
            ],
            'programada_at' => ['required', 'date_format:Y-m-d\TH:i', 'after_or_equal:now'],
            'duracion_minutos' => ['required', 'integer', 'between:15,720'],
            'consentimiento_firmado' => ['required', 'accepted'],
        ];

        if ($this->esReprogramacion()) {
            return $reglas;
        }

        return [
            'atencion_id' => ['required', 'integer'],
            ...$reglas,
            'propietario_id' => ['nullable', 'integer'],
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
        $accion = $this->esReprogramacion() ? 'reprogramar' : 'programar';

        return [
            'programada_at.after_or_equal' => 'La fecha de cirugía debe ser actual o futura.',
            'consentimiento_firmado.accepted' => "Confirma que el propietario firmó el consentimiento antes de {$accion} la cirugía.",
        ];
    }

    /**
     * Elige la bolsa de errores antes de lanzar la excepción de validación:
     * la programación desde el tablero usa `programarCirugia` para no
     * mezclarse con los demás formularios de la pantalla; la reprogramación
     * conserva `default` porque su formulario está solo en su propia vista.
     */
    protected function failedValidation(Validator $validator): void
    {
        $this->errorBag = $this->esReprogramacion() ? 'default' : 'programarCirugia';

        parent::failedValidation($validator);
    }

    /**
     * La programación vuelve a la pestaña de cirugías del tablero; la
     * reprogramación vuelve a su formulario (URL anterior).
     */
    protected function getRedirectUrl(): string
    {
        if ($this->esReprogramacion()) {
            return parent::getRedirectUrl();
        }

        return route('portal.hospitalizaciones.index', ['pestana' => 'cirugias']);
    }

    /**
     * Indica si la petición reprograma una cirugía existente (la ruta
     * incluye el parámetro `cirugia`). Es lo que distingue ambos usos de
     * esta Form Request, porque solo `portal.cirugias.reprogramar.update`
     * declara ese parámetro.
     */
    private function esReprogramacion(): bool
    {
        return $this->route('cirugia') !== null;
    }
}
