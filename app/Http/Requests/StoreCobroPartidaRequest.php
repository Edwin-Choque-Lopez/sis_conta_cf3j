<?php

namespace App\Http\Requests;

use App\Support\Montos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al relacionar un comprobante con las deudas que cobra; los topes se revisan en el controlador, con las filas bloqueadas
class StoreCobroPartidaRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'comprobante_id' => ['required', 'integer', Rule::exists('comprobantes', 'id')],
            'cobros' => ['required', 'array', 'min:1', 'max:200'],
            'cobros.*.partida_id' => ['required', 'integer', 'distinct', Rule::exists('partidas_por_cobrar', 'id')],
            'cobros.*.monto' => ['required', 'string', 'regex:'.Montos::FORMATO, 'regex:/[1-9]/'],
        ];
    }

    public function messages(): array
    {
        return [
            'comprobante_id.required' => 'Elija el comprobante del cobro.',
            'cobros.required' => 'Escriba cuánto se cobra de al menos una deuda.',
            'cobros.*.monto.required' => 'Escriba el monto cobrado.',
            'cobros.*.monto.regex' => 'Escriba montos mayores a cero con hasta 2 decimales (ej.: 1050.50).',
        ];
    }

    public function attributes(): array
    {
        return ['comprobante_id' => 'comprobante', 'cobros.*.partida_id' => 'deuda', 'cobros.*.monto' => 'monto'];
    }
}
