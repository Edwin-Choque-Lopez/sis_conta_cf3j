<?php

namespace App\Http\Requests;

use App\Http\Requests\Concerns\PideConfirmacion;
use App\Models\Comprobante;
use Illuminate\Validation\Validator;

// Validación al editar una entidad: las mismas reglas que al crearla y, si cambia el nombre, el aviso de los comprobantes donde sale
class UpdateEntidadRequest extends StoreEntidadRequest
{
    use PideConfirmacion;

    public function after(): array
    {
        return [
            ...parent::after(),
            fn (Validator $cf3j_validador) => $this->pedirConfirmacion($cf3j_validador, function () {
                $cf3j_entidad = $this->route('entidad');

                return $this->input('razon_social') === $cf3j_entidad->razon_social ? null
                    : Comprobante::avisoCambioNombre($cf3j_entidad->comprobantes()->getQuery());
            }),
        ];
    }
}
