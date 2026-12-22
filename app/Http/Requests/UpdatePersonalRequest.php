<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PideConfirmacion;
use App\Models\Comprobante;
use Illuminate\Validation\Validator;

// Validación al editar al personal: las mismas reglas que al crearlo y, si cambia el nombre, el aviso de los comprobantes donde sale
class UpdatePersonalRequest extends StorePersonalRequest
{
    use PideConfirmacion;

    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, function () {
                $cf3j_personal = $this->route('personal');
                $cf3j_mismoNombre = $this->input('nombres') === $cf3j_personal->nombres && $this->input('apellidos') === $cf3j_personal->apellidos;

                return $cf3j_mismoNombre ? null : Comprobante::avisoCambioNombre($cf3j_personal->comprobantes()->getQuery());
            }),
        ];
    }
}
