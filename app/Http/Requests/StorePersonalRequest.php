<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\Entidad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al registrar un personal (UpdatePersonalRequest reutiliza estas reglas)
class StorePersonalRequest extends FormRequest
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

    // Reglas de cada campo (al editar, el CI único ignora al propio personal)
    public function rules(): array
    {
        return [
            'ci' => ['required', 'string', 'max:30', 'regex:'.self::CI, Rule::unique('personal', 'ci')->ignore($this->route('personal'))],
            'nombres' => ['required', 'string', 'max:35', 'regex:'.self::SOLO_LETRAS],
            'apellidos' => ['required', 'string', 'max:35', 'regex:'.self::SOLO_LETRAS],
            'cargo' => ['required', 'string', 'max:40', 'regex:'.self::SOLO_LETRAS],
        ];
    }

    // Una persona no se registra dos veces: si está activa en Entidades, no se repite en Personal
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                // Los repetidos que ya existían se pueden seguir editando
                if ($this->route('personal')?->ci === $this->input('ci') || $cf3j_validador->errors()->has('ci')) {
                    return;
                }

                if ($cf3j_entidad = Entidad::activaConCi($this->input('ci'))) {
                    $cf3j_validador->errors()->add('ci', "Este CI ya está en Entidades ({$cf3j_entidad->razon_social}): desactive esa entidad antes de registrar a la persona en Personal.");
                }
            },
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
