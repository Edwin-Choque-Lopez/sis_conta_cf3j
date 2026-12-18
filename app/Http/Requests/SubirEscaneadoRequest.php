<?php

namespace App\Http\Requests;

use App\Models\ComprobanteEscaneado;
use Illuminate\Foundation\Http\FormRequest;

// Validación del comprobante escaneado al subirlo o reemplazarlo: un PDF de hasta 10 MB
class SubirEscaneadoRequest extends FormRequest
{
    // El permiso ya lo valida el middleware del controlador
    public function authorize(): bool
    {
        return true;
    }

    // Solo PDF (por extensión y por contenido) y tamaño máximo
    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:'.ComprobanteEscaneado::MAX_KB],
        ];
    }

    // Mensajes propios
    public function messages(): array
    {
        return [
            'archivo.required' => 'Elija el PDF del comprobante escaneado.',
            'archivo.file' => 'No se pudo recibir el archivo; vuelva a intentarlo.',
            'archivo.uploaded' => 'No se pudo subir el archivo: puede superar el tamaño que acepta el servidor.',
            'archivo.mimes' => 'El escaneado debe ser un archivo PDF.',
            'archivo.mimetypes' => 'El escaneado debe ser un archivo PDF.',
            'archivo.max' => 'El PDF no puede pesar más de '.(ComprobanteEscaneado::MAX_KB / 1024).' MB.',
        ];
    }
}
