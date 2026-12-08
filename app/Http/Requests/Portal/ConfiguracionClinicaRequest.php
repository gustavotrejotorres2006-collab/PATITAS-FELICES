<?php

namespace App\Http\Requests\Portal;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida los datos públicos de contacto de la clínica.
 *
 * - Todos los campos son opcionales: un campo vacío se deja de mostrar.
 * - El WhatsApp se normaliza a solo dígitos (código de país incluido), el
 *   formato que exige `wa.me`.
 * - Las redes sociales deben ser URL http(s).
 */
class ConfiguracionClinicaRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Deja el WhatsApp solo con dígitos antes de validarlo.
     */
    protected function prepareForValidation(): void
    {
        $whatsapp = $this->input('whatsapp');

        if (is_string($whatsapp)) {
            $this->merge(['whatsapp' => preg_replace('/\D+/', '', $whatsapp) ?: null]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'telefono' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+()\s.\-]+$/'],
            'whatsapp' => ['nullable', 'digits_between:10,15'],
            'correo' => ['nullable', 'string', 'email', 'max:255'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'horario' => ['nullable', 'string', 'max:120'],
            'facebook_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
            'instagram_url' => ['nullable', 'string', 'max:255', 'url:http,https'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'telefono.regex' => 'El teléfono solo admite números, espacios y los signos + ( ) . -',
            'whatsapp.digits_between' => 'El WhatsApp debe tener entre 10 y 15 dígitos, con el código de país.',
            'facebook_url.url' => 'Escribe la dirección completa de Facebook, por ejemplo https://facebook.com/tu-clinica.',
            'instagram_url.url' => 'Escribe la dirección completa de Instagram, por ejemplo https://instagram.com/tu-clinica.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'telefono' => 'teléfono',
            'whatsapp' => 'WhatsApp',
            'correo' => 'correo electrónico',
            'direccion' => 'dirección',
            'horario' => 'horario',
            'facebook_url' => 'Facebook',
            'instagram_url' => 'Instagram',
        ];
    }

    /**
     * Datos validados para `ConfiguracionClinicaService`.
     *
     * @return array<string, ?string>
     */
    public function datosContacto(): array
    {
        return $this->safe()->only(['telefono', 'whatsapp', 'correo', 'direccion', 'horario', 'facebook_url', 'instagram_url']);
    }
}
