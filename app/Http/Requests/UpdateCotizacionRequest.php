<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;

// Validación al corregir una cotización: la fecha no se cambia
class UpdateCotizacionRequest extends StoreCotizacionRequest
{
    // Las mismas reglas que al registrar, sin la fecha
    public function rules(): array
    {
        return Arr::except(parent::rules(), ['fecha']);
    }
}
