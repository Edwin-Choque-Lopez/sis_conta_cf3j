<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\NormalizaTextos;
use App\Models\Comprobante;
use Illuminate\Foundation\Http\FormRequest;

// Validación del motivo al anular un comprobante
class AnularComprobanteRequest extends FormRequest
{
    use NormalizaTextos;

    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->limpiarCampos(['motivo']);
    }

    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:'.Comprobante::MIN_GLOSA, 'max:'.Comprobante::MAX_GLOSA, 'regex:'.self::TEXTO_DESCRIPTIVO],
        ];
    }

    public function messages(): array
    {
        return [
            'motivo.required' => 'Escriba el motivo de la anulación.',
            'motivo.min' => 'El motivo de la anulación debe tener al menos :min caracteres.',
            'motivo.regex' => 'Solo se permiten letras, números, espacios y los signos '.self::SIGNOS_DESCRIPTIVOS,
        ];
    }

    public function attributes(): array
    {
        return ['motivo' => 'motivo'];
    }
}
