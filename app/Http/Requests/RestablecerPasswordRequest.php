<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

// Validación al restablecer la contraseña de un usuario (se escribe dos veces)
class RestablecerPasswordRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Mismas reglas de contraseña que al crear el usuario
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:72', 'confirmed', StoreUsuarioRequest::reglaPassword()],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'password.confirmed' => 'Las contraseñas no coinciden.',
        ];
    }

    // Nombres de los campos en los mensajes de error
    public function attributes(): array
    {
        return [
            'password' => 'contraseña',
        ];
    }
}
