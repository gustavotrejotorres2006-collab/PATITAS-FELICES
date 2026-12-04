<?php

namespace App\Http\Requests\Portal;

use App\Models\BloqueoAgenda;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida el alta (POST) y la edición (PUT/PATCH) de un bloqueo de agenda.
 *
 * - `alcance` indica si el bloqueo es de un profesional (`profesional`) o un
 *   cierre de toda la clínica (`clinica`, `profesional_id` nulo).
 * - `inicio` y `fin` llegan de un `<input type="datetime-local">`
 *   (`Y-m-d\TH:i`) y se interpretan en la zona horaria de la aplicación.
 * - Al crear, el bloqueo debe terminar en el futuro; al editar se admite un
 *   bloqueo ya vencido para corregir el registro.
 * - La duración no puede superar `DURACION_MAXIMA_DIAS`.
 */
class BloqueoAgendaRequest extends FormRequest
{
    /**
     * Formato de fecha y hora de los campos `inicio` y `fin`.
     */
    private const FORMATO_FECHA_HORA = 'Y-m-d\TH:i';

    /**
     * Duración máxima de un bloqueo, en días.
     */
    public const DURACION_MAXIMA_DIAS = 366;

    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición actual.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'alcance' => ['required', 'string', Rule::in(['profesional', 'clinica'])],
            'profesional_id' => [
                'required_if:alcance,profesional',
                'prohibited_if:alcance,clinica',
                'nullable',
                'integer',
                Rule::exists('profesionales', 'id'),
            ],
            'inicio' => ['required', 'date_format:'.self::FORMATO_FECHA_HORA],
            'fin' => [
                'required',
                'date_format:'.self::FORMATO_FECHA_HORA,
                'after:inicio',
                ...($this->bloqueoActual() === null ? ['after:now'] : []),
                $this->reglaDuracionMaxima(),
            ],
            'motivo' => ['nullable', 'string', 'max:255'],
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
            'alcance.required' => 'Indica si el bloqueo es de un profesional o de toda la clínica.',
            'alcance.in' => 'El alcance del bloqueo no es válido.',
            'profesional_id.required_if' => 'Selecciona el profesional cuya agenda se bloquea.',
            'profesional_id.prohibited_if' => 'Un cierre de toda la clínica no se asigna a un profesional.',
            'profesional_id.integer' => 'El profesional seleccionado no es válido.',
            'profesional_id.exists' => 'El profesional seleccionado no existe.',
            'inicio.required' => 'Indica la fecha y hora de inicio del bloqueo.',
            'inicio.date_format' => 'La fecha y hora de inicio deben tener el formato AAAA-MM-DD HH:MM.',
            'fin.required' => 'Indica la fecha y hora de fin del bloqueo.',
            'fin.date_format' => 'La fecha y hora de fin deben tener el formato AAAA-MM-DD HH:MM.',
            'fin.after' => 'El fin del bloqueo debe ser posterior a su inicio y, al registrarlo, a la fecha y hora actuales.',
            'motivo.string' => 'El motivo del bloqueo no es válido.',
            'motivo.max' => 'El motivo del bloqueo no puede superar 255 caracteres.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'alcance' => 'alcance',
            'profesional_id' => 'profesional',
            'inicio' => 'inicio',
            'fin' => 'fin',
            'motivo' => 'motivo',
        ];
    }

    /**
     * Datos del bloqueo aptos para asignación masiva. Un cierre de clínica
     * siempre queda con `profesional_id` nulo.
     *
     * @return array{profesional_id: ?int, inicio: CarbonImmutable, fin: CarbonImmutable, motivo: ?string}
     */
    public function datosBloqueo(): array
    {
        $datos = $this->validated();
        $motivo = trim((string) ($datos['motivo'] ?? ''));

        return [
            'profesional_id' => $datos['alcance'] === 'clinica' ? null : (int) $datos['profesional_id'],
            'inicio' => $this->fechaHoraValidada($datos['inicio']),
            'fin' => $this->fechaHoraValidada($datos['fin']),
            'motivo' => $motivo !== '' ? $motivo : null,
        ];
    }

    /**
     * Rechaza bloqueos más largos que `DURACION_MAXIMA_DIAS`. Solo evalúa
     * cuando ambos extremos tienen el formato correcto: los demás errores los
     * informan las reglas de formato.
     */
    private function reglaDuracionMaxima(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $inicio = $this->input('inicio');

            if (! is_string($inicio) || ! is_string($value)) {
                return;
            }

            $desde = $this->fechaHora($inicio);
            $hasta = $this->fechaHora($value);

            if ($desde === null || $hasta === null) {
                return;
            }

            if ($hasta->gt($desde->addDays(self::DURACION_MAXIMA_DIAS))) {
                $fail('Un bloqueo no puede durar más de '.self::DURACION_MAXIMA_DIAS.' días.');
            }
        };
    }

    /**
     * Interpreta un valor `Y-m-d\TH:i` en la zona horaria de la aplicación;
     * `null` si no tiene ese formato exacto.
     */
    private function fechaHora(string $valor): ?CarbonImmutable
    {
        try {
            $fecha = CarbonImmutable::createFromFormat('!'.self::FORMATO_FECHA_HORA, $valor);
        } catch (InvalidFormatException) {
            return null;
        }

        if ($fecha === null || $fecha->format(self::FORMATO_FECHA_HORA) !== $valor) {
            return null;
        }

        return $fecha;
    }

    /**
     * Interpreta un valor ya validado con `FORMATO_FECHA_HORA`.
     */
    private function fechaHoraValidada(string $valor): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!'.self::FORMATO_FECHA_HORA, $valor);
    }

    /**
     * Bloqueo de la ruta en una edición; `null` en el alta.
     */
    private function bloqueoActual(): ?BloqueoAgenda
    {
        $bloqueo = $this->route('bloqueo');

        return $bloqueo instanceof BloqueoAgenda ? $bloqueo : null;
    }
}
