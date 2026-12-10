<?php

namespace App\Http\Requests\Portal;

use App\Services\ReporteVentasService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Valida el rango del reporte de ventas: fechas `Y-m-d` opcionales (por
 * defecto, del primer día del mes en curso a hoy), la final no anterior a la
 * inicial y como máximo `ReporteVentasService::MAX_DIAS` días.
 */
class ReporteVentasRequest extends FormRequest
{
    /**
     * La autorización por rol la aplica `RoleMiddleware` en la ruta.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
        ];
    }

    /**
     * Comprueba la longitud del rango con las fechas ya normalizadas.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                [$desde, $hasta] = $this->rango();

                if ($hasta->lessThan($desde)) {
                    $validator->errors()->add('hasta', 'La fecha final no puede ser anterior a la fecha inicial.');

                    return;
                }

                if ($desde->diffInDays($hasta) + 1 > ReporteVentasService::MAX_DIAS) {
                    $validator->errors()->add('hasta', 'El rango admite como máximo '.ReporteVentasService::MAX_DIAS.' días.');
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'desde.date_format' => 'La fecha inicial debe tener el formato AAAA-MM-DD.',
            'hasta.date_format' => 'La fecha final debe tener el formato AAAA-MM-DD.',
            'hasta.after_or_equal' => 'La fecha final no puede ser anterior a la fecha inicial.',
        ];
    }

    /**
     * Rango del reporte, al inicio de cada día.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function rango(): array
    {
        $desde = $this->input('desde');
        $hasta = $this->input('hasta');

        return [
            filled($desde) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $desde) : CarbonImmutable::today()->startOfMonth(),
            filled($hasta) ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $hasta) : CarbonImmutable::today(),
        ];
    }
}
