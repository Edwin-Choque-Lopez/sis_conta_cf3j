<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al registrar a mano la cotización de un día (UpdateCotizacionRequest reutiliza estas reglas)
class StoreCotizacionRequest extends FormRequest
{
    use NormalizaTextos;

    // Dólar: hasta 4 enteros y 4 decimales, mayor a cero (lo usa también el tipo de cambio del comprobante)
    public const VALOR_USD = '/^(?=.*[1-9])\d{1,4}(\.\d{1,4})?$/';

    // UFV: hasta 4 enteros y 5 decimales, mayor a cero
    public const VALOR_UFV = '/^(?=.*[1-9])\d{1,4}(\.\d{1,5})?$/';

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Quita los espacios sobrantes
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['fecha', 'valor_usd', 'valor_ufv']);
    }

    // Reglas de cada campo
    public function rules(): array
    {
        return [
            'fecha' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.now()->toDateString(), Rule::unique('cotizaciones', 'fecha')],
            'valor_usd' => ['required', 'string', 'regex:'.self::VALOR_USD],
            'valor_ufv' => ['required', 'string', 'regex:'.self::VALOR_UFV],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'fecha.before_or_equal' => 'La fecha no puede ser posterior a hoy.',
            'fecha.unique' => 'Ya hay una cotización de esa fecha: edítela en la lista.',
            'valor_usd.regex' => 'Escriba un valor mayor a cero con hasta 4 decimales (ej.: 11.71).',
            'valor_ufv.regex' => 'Escriba un valor mayor a cero con hasta 5 decimales (ej.: 3.39879).',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return ['fecha' => 'fecha', 'valor_usd' => 'dólar', 'valor_ufv' => 'UFV'];
    }
}
