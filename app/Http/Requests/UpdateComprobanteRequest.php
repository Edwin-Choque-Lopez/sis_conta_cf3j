<?php

namespace App\Http\Requests;

use Illuminate\Support\Arr;

// Validación al editar: el tipo, el número y el destinatario no se cambian (se ignoran aunque lleguen)
class UpdateComprobanteRequest extends StoreComprobanteRequest
{
    // Campos que fija el registro y no se editan
    public const CAMPOS_FIJOS = ['tipo_comprobante', 'destinatario_tipo', 'entidad_id', 'empleado_id'];

    // Las mismas reglas que al registrar, sin los campos fijos
    public function rules(): array
    {
        return Arr::except(parent::rules(), self::CAMPOS_FIJOS);
    }
}
