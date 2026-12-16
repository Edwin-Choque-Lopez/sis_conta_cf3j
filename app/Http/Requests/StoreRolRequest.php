<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al crear un rol (UpdateRolRequest reutiliza estas reglas)
class StoreRolRequest extends FormRequest
{
    use NormalizaTextos;

    // Solo llega el SUPER ADMINISTRADOR: lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // El nombre se guarda sin espacios sobrantes y en mayúsculas
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['name']);

        if (is_string($this->input('name'))) {
            $this->merge(['name' => mb_strtoupper($this->input('name'))]);
        }
    }

    // Reglas de cada campo (al editar, el nombre único ignora al propio rol)
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:50', 'regex:'.self::SOLO_LETRAS, Rule::unique('roles', 'name')->ignore($this->route('rol'))],
            'permisos' => ['required', 'array', 'min:1'],
            'permisos.*' => ['string', 'distinct', Rule::exists('permissions', 'name')],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'name.regex' => 'El nombre del rol solo puede contener letras y espacios.',
            'name.unique' => 'Ya existe un rol con este nombre.',
            'permisos.required' => 'Marque al menos un permiso.',
            'permisos.min' => 'Marque al menos un permiso.',
            'permisos.*.exists' => 'Uno de los permisos marcados no existe.',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'name' => 'nombre del rol',
            'permisos' => 'permisos',
        ];
    }
}
