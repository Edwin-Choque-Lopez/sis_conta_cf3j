<?php

namespace App\Http\Requests;

use App\Models\DocumentoIdentidad;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

// Validación del documento de identidad de una entidad: tipo (CI o NIT, solo al subir) y un PDF de hasta 10 MB
class SubirDocumentoIdentidadRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Al reemplazar el tipo no cambia, así que no se pide
    public function rules(): array
    {
        $cf3j_reglas = [
            'archivo' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.DocumentoIdentidad::MAX_KB],
        ];

        if (! $this->route('documento')) {
            $cf3j_reglas['tipo'] = ['required', Rule::in(array_keys(DocumentoIdentidad::TIPOS))];
        }

        return $cf3j_reglas;
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'tipo.required' => 'Elija si el documento es CI o NIT.',
            'tipo.in' => 'El documento debe ser CI o NIT.',
            'archivo.required' => 'Elija el PDF del documento escaneado.',
            'archivo.file' => 'No se pudo recibir el archivo; vuelva a intentarlo.',
            'archivo.uploaded' => 'No se pudo subir el archivo: puede superar el tamaño que acepta el servidor.',
            'archivo.mimes' => 'El documento debe ser un archivo PDF.',
            'archivo.mimetypes' => 'El documento debe ser un archivo PDF.',
            'archivo.max' => 'El PDF no puede pesar más de '.(DocumentoIdentidad::MAX_KB / 1024).' MB.',
        ];
    }
}
