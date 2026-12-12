<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// [EJEMPLO] Validación al editar una cuenta (el código único ignora la cuenta actual)
class UpdateCuentaRequest extends FormRequest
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
        $cuenta = $this->route('cuenta');

        return [
            'codigo' => ['required', 'string', 'max:20', Rule::unique('cuentas', 'codigo')->ignore($cuenta)],
            'nombre' => ['required', 'string', 'max:150'],
            'tipo' => ['required', 'in:activo,pasivo,patrimonio,ingreso,egreso'],
            'nivel' => ['required', 'integer', 'min:1', 'max:9'],
            'cuenta_padre_id' => ['nullable', 'exists:cuentas,id', Rule::notIn([$cuenta->id])],
            'es_de_movimiento' => ['boolean'],
        ];
    }
}
