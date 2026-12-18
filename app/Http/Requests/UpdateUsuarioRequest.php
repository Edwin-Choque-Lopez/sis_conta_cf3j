<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al editar un usuario: correo y rol (el personal y la contraseña se cambian por separado)
class UpdateUsuarioRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // El correo se guarda sin espacios y en minúsculas
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => mb_strtolower(trim($this->input('email')))]);
        }
    }

    // Reglas de cada campo (el rol solo se aplica si el usuario puede asignar roles)
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:60', Rule::unique('usuarios', 'email')->ignore($this->route('usuario'))],
            'rol' => ['nullable', 'string', Rule::exists('roles', 'name')],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'email.unique' => 'Ya existe un usuario con este correo.',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'email' => 'correo electrónico',
            'rol' => 'rol',
        ];
    }
}
