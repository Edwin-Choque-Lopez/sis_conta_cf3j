<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

// [EJEMPLO] Validación al crear una cuenta
class StoreCuentaRequest extends FormRequest
{
    /**
     * El permiso ya lo valida el middleware del controlador.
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
            'codigo' => ['required', 'string', 'max:20', 'unique:cuentas,codigo'],
            'nombre' => ['required', 'string', 'max:150'],
            'tipo' => ['required', 'in:activo,pasivo,patrimonio,ingreso,egreso'],
            'nivel' => ['required', 'integer', 'min:1', 'max:9'],
            'cuenta_padre_id' => ['nullable', 'exists:cuentas,id'],
            'es_de_movimiento' => ['boolean'],
        ];
    }
}
