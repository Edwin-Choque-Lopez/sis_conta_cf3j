<?php

namespace App\Http\Requests;

// Validación al editar una partida: la cuenta y el comprobante no se cambian
class UpdatePartidaRequest extends StorePartidaRequest
{
    public function rules(): array
    {
        return $this->reglasDatos($this->route('partida')->comprobante_id === null);
    }
}
