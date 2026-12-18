<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al registrar un empleado (UpdateEmpleadoRequest reutiliza estas reglas)
class StoreEmpleadoRequest extends FormRequest
{
    use NormalizaTextos;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia espacios y pone el CI en mayúsculas antes de validar
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['ci', 'nombres', 'apellidos', 'cargo']);

        if (is_string($this->input('ci'))) {
            $this->merge(['ci' => mb_strtoupper(str_replace(' ', '', $this->input('ci')))]);
        }
    }

    // Reglas de cada campo (al editar, el CI único ignora al propio empleado)
    public function rules(): array
    {
        return [
            'ci' => ['required', 'string', 'max:30', 'regex:'.self::CI, Rule::unique('empleados', 'ci')->ignore($this->route('empleado'))],
            'nombres' => ['required', 'string', 'max:35', 'regex:'.self::SOLO_LETRAS],
            'apellidos' => ['required', 'string', 'max:35', 'regex:'.self::SOLO_LETRAS],
            'cargo' => ['required', 'string', 'max:40', 'regex:'.self::SOLO_LETRAS],
        ];
    }

    // Mensajes propios para las expresiones regulares
    public function messages(): array
    {
        return [
            'ci.regex' => 'El CI debe tener de 5 a 10 dígitos y, si corresponde, un complemento (ej.: 1234567-1B).',
            'ci.unique' => 'Ya existe una persona del personal registrada con este CI.',
            'nombres.regex' => 'Los nombres solo pueden contener letras y espacios.',
            'apellidos.regex' => 'Los apellidos solo pueden contener letras y espacios.',
            'cargo.regex' => 'El cargo solo puede contener letras y espacios.',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'ci' => 'CI',
            'nombres' => 'nombres',
            'apellidos' => 'apellidos',
            'cargo' => 'cargo',
        ];
    }
}
