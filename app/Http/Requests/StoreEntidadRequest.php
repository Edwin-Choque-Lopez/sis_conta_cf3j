<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\Entidad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al registrar una entidad (UpdateEntidadRequest reutiliza estas reglas)
class StoreEntidadRequest extends FormRequest
{
    use NormalizaTextos;

    // Persona natural: CI o NIT, con complemento opcional (1234567-1B)
    public const NIT_CI_PERSONA = '/^\d{5,15}(-\d[A-Z])?$/';

    // Empresa: NIT, solo dígitos
    public const NIT_EMPRESA = '/^\d{5,15}$/';

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia espacios; razón social en mayúsculas y NIT/CI sin espacios
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['razon_social', 'nit_ci']);

        if (is_string($this->input('razon_social'))) {
            $this->merge(['razon_social' => mb_strtoupper($this->input('razon_social'))]);
        }

        if (is_string($this->input('nit_ci'))) {
            $this->merge(['nit_ci' => mb_strtoupper(str_replace(' ', '', $this->input('nit_ci')))]);
        }
    }

    // Reglas de cada campo (al editar, el NIT/CI único ignora a la propia entidad)
    public function rules(): array
    {
        $cf3j_formatoNitCi = $this->input('tipo_persona') === 'JURIDICA' ? self::NIT_EMPRESA : self::NIT_CI_PERSONA;

        return [
            'tipo_persona' => ['required', 'string', Rule::in(array_keys(Entidad::TIPOS_PERSONA))],
            'tipo_entidad' => ['required', 'string', Rule::in(array_keys(Entidad::TIPOS_ENTIDAD))],
            'nit_ci' => ['required', 'string', 'max:30', 'regex:'.$cf3j_formatoNitCi, Rule::unique('entidades', 'nit_ci')->ignore($this->route('entidad'))],
            'razon_social' => ['required', 'string', 'max:150', 'regex:'.self::NOMBRE_GENERAL],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'tipo_persona.in' => 'Elija persona natural o empresa.',
            'tipo_entidad.in' => 'Elija un tipo de entidad de la lista.',
            'nit_ci.regex' => $this->input('tipo_persona') === 'JURIDICA'
                ? 'El NIT de una empresa solo admite dígitos (de 5 a 15).'
                : 'El CI o NIT debe tener de 5 a 15 dígitos y, si corresponde, un complemento (ej.: 1234567-1B).',
            'nit_ci.unique' => 'Ya existe una entidad registrada con este NIT/CI.',
            'razon_social.regex' => 'Solo se permiten letras, números, espacios y los signos . , - ( ) " / &',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'tipo_persona' => 'tipo de persona',
            'tipo_entidad' => 'tipo de entidad',
            'nit_ci' => 'NIT/CI',
            'razon_social' => $this->input('tipo_persona') === 'NATURAL' ? 'nombre completo' : 'razón social',
        ];
    }
}
