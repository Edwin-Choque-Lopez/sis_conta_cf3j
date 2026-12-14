<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Validación al editar una cuenta: solo cambian el nombre y la descripción (código, nivel y padre son fijos)
class UpdateCuentaRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'nombre_cuenta' => ['required', 'string', 'max:150'],
            'descripcion_uso' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'nombre_cuenta' => 'nombre de la cuenta',
            'descripcion_uso' => 'descripción de uso',
        ];
    }
}
