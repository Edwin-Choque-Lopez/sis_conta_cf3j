<?php

namespace App\Http\Requests;

// Validación al editar un documento general: las mismas reglas, con el PDF opcional
class UpdateDocumentoGeneralRequest extends StoreDocumentoGeneralRequest
{
    // Sin archivo se conserva el PDF actual
    protected function reglaArchivo(): string
    {
        return 'nullable';
    }

    // El aviso solo sale si cambió el tipo o el código
    protected function avisoRepetido(): ?string
    {
        $cf3j_documento = $this->route('documento');

        return $cf3j_documento->tipo === $this->input('tipo') && $cf3j_documento->codigo === $this->input('codigo')
            ? null
            : parent::avisoRepetido();
    }
}
