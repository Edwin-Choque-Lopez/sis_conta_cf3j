<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación al editar una cuenta: solo cambian el nombre y la descripción (código, nivel y padre son fijos)
class UpdateCuentaRequest extends FormRequest
{
    use NormalizaTextos;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Limpia espacios y pone el nombre en mayúsculas, como el resto del plan
    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['nombre_cuenta', 'descripcion_uso']);

        if (is_string($this->input('nombre_cuenta'))) {
            $this->merge(['nombre_cuenta' => mb_strtoupper($this->input('nombre_cuenta'))]);
        }
    }

    // El nombre no puede repetirse entre las cuentas hermanas (se ignora la propia)
    public function rules(): array
    {
        $cuenta = $this->route('cuenta');

        return [
            'nombre_cuenta' => ['required', 'string', 'max:'.StoreCuentaRequest::MAX_NOMBRE, 'regex:'.self::NOMBRE_GENERAL,
                Rule::unique('plan_cuentas', 'nombre_cuenta')->where('cuenta_padre_id', $cuenta?->cuenta_padre_id)->ignore($cuenta)],
            'descripcion_uso' => ['nullable', 'string', 'max:'.StoreCuentaRequest::MAX_DESCRIPCION, 'regex:'.self::TEXTO_DESCRIPTIVO],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'nombre_cuenta.regex' => 'El nombre solo puede contener letras, números, espacios y los signos . , - ( ) " / &',
            'descripcion_uso.regex' => 'La descripción solo puede contener letras, números, espacios y los signos . , ; : - ( ) " \' / & % ¿ ? ¡ !',
            'nombre_cuenta.unique' => 'Ya existe otra cuenta con este nombre en la misma cuenta padre.',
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
