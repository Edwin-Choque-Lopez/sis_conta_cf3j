<?php

namespace App\Http\Requests;

// Validación al editar una partida: la cuenta y el comprobante (con quien debe y su glosa) no se cambian
class UpdatePartidaRequest extends StorePartidaRequest
{
    public function rules(): array
    {
        return $this->reglasDatos();
    }
}
