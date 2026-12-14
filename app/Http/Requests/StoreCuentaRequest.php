<?php

namespace App\Http\Requests;

use App\Models\Cuenta;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

// Validación al crear una subcuenta (el código, el nivel y acepta_movimiento los calcula el sistema)
class StoreCuentaRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'cuenta_padre_id' => ['required', 'integer', 'exists:plan_cuentas,id'],
            'nombre_cuenta' => ['required', 'string', 'max:150'],
            'descripcion_uso' => ['nullable', 'string', 'max:2000'],
        ];
    }

    // Reglas del plan de cuentas que dependen de la cuenta padre
    public function after(): array
    {
        return [
            function (Validator $validator) {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $padre = Cuenta::find($this->integer('cuenta_padre_id'));

                $error = match (true) {
                    ! $padre->estado => 'La cuenta padre está desactivada.',
                    $padre->nivel >= Cuenta::NIVEL_MAXIMO => 'El plan de cuentas admite como máximo '.Cuenta::NIVEL_MAXIMO.' niveles.',
                    $padre->tieneMovimientos() => 'La cuenta padre ya tiene movimientos registrados; no se le pueden crear subcuentas.',
                    $padre->siguienteCodigoHijo() === null => 'Se agotaron los códigos disponibles para subcuentas de esta cuenta.',
                    default => null,
                };

                if ($error) {
                    $validator->errors()->add('cuenta_padre_id', $error);
                }
            },
        ];
    }

    public function attributes(): array
    {
        return [
            'cuenta_padre_id' => 'cuenta padre',
            'nombre_cuenta' => 'nombre de la cuenta',
            'descripcion_uso' => 'descripción de uso',
        ];
    }
}
