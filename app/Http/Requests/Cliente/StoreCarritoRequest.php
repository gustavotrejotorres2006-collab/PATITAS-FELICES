<?php

namespace App\Http\Requests\Cliente;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreCarritoRequest extends FormRequest
{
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
            'producto_id' => ['required', 'integer', 'min:1'],
            'cantidad' => ['required', 'regex:/^\d{1,4}(\.\d{1,3})?$/', 'numeric', 'gt:0', 'max:9999.999', 'decimal:0,3'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cantidad.required' => 'Indica la cantidad que deseas agregar.',
            'cantidad.regex' => 'La cantidad debe escribirse solo con dígitos y hasta tres decimales, por ejemplo 2 o 1.5.',
            'cantidad.numeric' => 'La cantidad debe ser un número.',
            'cantidad.gt' => 'La cantidad debe ser mayor que cero.',
            'cantidad.max' => 'La cantidad máxima es 9999.999.',
            'cantidad.decimal' => 'La cantidad puede tener hasta tres decimales.',
        ];
    }
}
