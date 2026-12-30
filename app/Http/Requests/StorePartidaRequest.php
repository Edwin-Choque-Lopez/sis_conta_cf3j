<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\CuentaEstadoCuenta;
use App\Models\PartidaPorCobrar;
use App\Support\Montos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al registrar una partida por cobrar desde su comprobante, que ya dice quién debe y por qué (UpdatePartidaRequest la reutiliza)
class StorePartidaRequest extends FormRequest
{
    use NormalizaTextos;

    // Observaciones: solo letras, espacios y signos de puntuación (sin números)
    public const OBSERVACIONES = '/^[\pL\s.,;:\-()"\'\/¡!¿?]+$/u';

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia los textos
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['monto', 'observaciones']);
    }

    // Reglas de cada campo
    public function rules(): array
    {
        return [
            'comprobante_id' => ['required', 'integer', Rule::exists('comprobantes', 'id')],
            'cuenta_id' => ['required', 'integer', Rule::in(CuentaEstadoCuenta::ids())],
            ...$this->reglasDatos(),
        ];
    }

    // Reglas de lo que también se puede editar
    protected function reglasDatos(): array
    {
        return [
            'monto' => ['required', 'string', 'regex:'.Montos::FORMATO, 'regex:/[1-9]/'],
            'observaciones' => ['nullable', 'string', 'max:'.PartidaPorCobrar::MAX_OBSERVACIONES, 'regex:'.self::OBSERVACIONES],
        ];
    }

    public function messages(): array
    {
        return [
            'comprobante_id.required' => 'La deuda se registra desde su comprobante.',
            'cuenta_id.in' => 'Elija una de las cuentas del Estado de Cuenta.',
            'observaciones.regex' => 'Solo se permiten letras, espacios y los signos . , ; : - ( ) " \' / ¡ ! ¿ ?',
            'monto.regex' => 'Escriba un monto mayor a cero con hasta 2 decimales (ej.: 1050.50).',
        ];
    }

    public function attributes(): array
    {
        return ['cuenta_id' => 'cuenta'];
    }
}
