<?php

namespace App\Http\Requests\Portal;

use App\Models\User;
use App\Models\VinculacionPropietario;
use App\Services\VinculacionPropietarioService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Valida la vinculación de una ficha de propietario con una cuenta de cliente.
 *
 * Las invariantes de negocio (rol de la cuenta, correo coincidente y
 * verificado, ficha sin cuenta) las comprueba `VinculacionPropietarioService`.
 */
class StoreVinculacionRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Reglas de validación de la petición.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'metodo_verificacion' => ['required', 'string', Rule::in(VinculacionPropietarioService::METODOS)],
            'evidencia' => [
                'nullable',
                Rule::requiredIf(fn (): bool => $this->input('metodo_verificacion') === VinculacionPropietario::METODO_PRESENCIAL),
                'string',
                'max:'.VinculacionPropietarioService::MAXIMO_EVIDENCIA,
                'not_regex:'.VinculacionPropietarioService::PATRON_NUMERO_DOCUMENTO,
            ],
            'confirmacion' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_id.required' => 'Selecciona la cuenta que se vinculará.',
            'user_id.integer' => 'La cuenta seleccionada no es válida.',
            'user_id.exists' => 'La cuenta seleccionada no existe.',
            'metodo_verificacion.required' => 'Selecciona cómo verificaste la identidad del titular.',
            'metodo_verificacion.in' => 'El método de verificación no es válido.',
            'evidencia.required' => 'Describe brevemente la verificación presencial (tipo de documento y últimos 4 dígitos, o una nota).',
            'evidencia.max' => 'La evidencia no puede superar :max caracteres.',
            'evidencia.not_regex' => 'No escribas el número completo del documento: indica solo el tipo y los últimos 4 dígitos.',
            'confirmacion.accepted' => 'Confirma que verificaste la identidad del titular.',
        ];
    }

    /**
     * URL a la que se regresa si la vinculación falla. En la verificación
     * presencial vuelve a la pantalla de vinculación con `?correo_cuenta=` de la
     * cuenta enviada, para que el formulario presencial se muestre de nuevo; en
     * los demás casos, a la página anterior. Solo se reutiliza el correo de una
     * cuenta de cliente activa: nunca se expone en la URL el correo del personal.
     */
    public function urlRegreso(): string
    {
        if ($this->input('metodo_verificacion') !== VinculacionPropietario::METODO_PRESENCIAL) {
            return parent::getRedirectUrl();
        }

        $userId = $this->input('user_id');
        $correo = is_numeric($userId)
            ? User::query()->cuentaPropietarioActiva()->whereKey((int) $userId)->value('users.email')
            : null;

        return route('portal.propietarios.vinculacion.create', array_filter([
            'propietario' => $this->route('propietario'),
            'correo_cuenta' => $correo,
        ]));
    }

    /**
     * URL de regreso cuando falla la validación de la petición.
     */
    protected function getRedirectUrl(): string
    {
        return $this->urlRegreso();
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'user_id' => 'cuenta',
            'metodo_verificacion' => 'método de verificación',
            'evidencia' => 'evidencia',
            'confirmacion' => 'confirmación',
        ];
    }
}
