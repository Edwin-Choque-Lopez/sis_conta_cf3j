<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

// Validación al crear la cuenta de acceso de un empleado
class StoreUsuarioRequest extends FormRequest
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

    // Reglas de cada campo
    public function rules(): array
    {
        return [
            'empleado_id' => ['required', 'integer', Rule::exists('empleados', 'id')->where('estado', true), Rule::unique('usuarios', 'empleado_id')],
            'email' => ['required', 'string', 'email', 'max:60', Rule::unique('usuarios', 'email')],
            'password' => ['required', 'string', 'max:72', 'confirmed', self::reglaPassword()],
            'rol' => ['required', 'string', Rule::exists('roles', 'name')],
        ];
    }

    // Contraseña: mínimo 8 caracteres con al menos una letra y un número
    public static function reglaPassword(): Password
    {
        return Password::min(8)->letters()->numbers();
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'empleado_id.exists' => 'El empleado no existe o está desactivado.',
            'empleado_id.unique' => 'Este empleado ya tiene un usuario.',
            'email.unique' => 'Ya existe un usuario con este correo.',
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'empleado_id' => 'empleado',
            'email' => 'correo electrónico',
            'password' => 'contraseña',
            'rol' => 'rol',
        ];
    }
}
