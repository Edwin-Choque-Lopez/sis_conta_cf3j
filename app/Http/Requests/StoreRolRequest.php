<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

// Validación al crear un rol (UpdateRolRequest reutiliza estas reglas)
class StoreRolRequest extends FormRequest
{
    use NormalizaTextos;

    // El permiso ya lo valida el middleware del controlador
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

    // Nadie otorga permisos que no tiene: solo se aceptan los propios o los que el rol ya tenía
    public function after(): array
    {
        return [
            function (Validator $cf3j_validador) {
                $cf3j_usuario = $this->user();

                if ($cf3j_validador->errors()->isNotEmpty() || $cf3j_usuario->esSuperAdministrador()) {
                    return;
                }

                $cf3j_yaTenia = $this->route('rol')?->permissions->pluck('name') ?? collect();
                $cf3j_ajenos = collect($this->input('permisos'))
                    ->diff($cf3j_usuario->getAllPermissions()->pluck('name'))
                    ->diff($cf3j_yaTenia);

                if ($cf3j_ajenos->isNotEmpty()) {
                    $cf3j_validador->errors()->add('permisos', 'No puede otorgar permisos que usted no tiene: '.$cf3j_ajenos->implode(', ').'.');
                }
            },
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
