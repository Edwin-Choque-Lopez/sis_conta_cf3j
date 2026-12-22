<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

// Guarda un archivo subido y comprueba que quedó en el disco antes de tocar la base de datos o borrar el anterior
trait GuardaArchivos
{
    public const ERROR_NO_GUARDADO = 'El servidor no pudo guardar el archivo (el disco puede estar lleno). No se cambió nada: vuelva a intentarlo o avise al administrador.';

    // Devuelve la ruta del archivo guardado; si el disco falla, vuelve al formulario con el error
    protected function guardarEnDisco(UploadedFile $cf3j_archivo, string $cf3j_carpeta, string $cf3j_nombre, string $cf3j_disco): string
    {
        // storeAs devuelve false (sin excepción) cuando no pudo escribir
        $cf3j_ruta = $cf3j_archivo->storeAs($cf3j_carpeta, $cf3j_nombre, $cf3j_disco);

        if (! is_string($cf3j_ruta) || $cf3j_ruta === '') {
            Log::error('No se pudo guardar un archivo subido.', ['disco' => $cf3j_disco, 'ruta' => $cf3j_carpeta.'/'.$cf3j_nombre]);

            throw ValidationException::withMessages(['archivo' => self::ERROR_NO_GUARDADO]);
        }

        return $cf3j_ruta;
    }
}
