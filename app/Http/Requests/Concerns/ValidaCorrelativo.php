<?php

namespace App\Http\Requests\Concerns;

use App\Models\Cuenta;
use Illuminate\Validation\Validator;

// Valida el correlativo que el usuario escribe para el código de una cuenta (crear y editar)
trait ValidaCorrelativo
{
    // Exactamente los dígitos del nivel, distinto de cero y sin repetir el código de otra cuenta (activa o desactivada)
    protected function validarCorrelativo(Validator $validator, Cuenta $padre, ?Cuenta $actual = null): void
    {
        $correlativo = $this->input('correlativo');
        $digitos = Cuenta::DIGITOS_POR_NIVEL[$padre->nivel + 1] ?? null;

        if ($correlativo === null || $correlativo === '' || $digitos === null) {
            return;
        }

        if (! is_string($correlativo) || ! preg_match('/^\d{'.$digitos.'}$/', $correlativo) || (int) $correlativo === 0) {
            $validator->errors()->add('correlativo', "El correlativo debe tener exactamente {$digitos} dígitos (por ejemplo, "
                .str_pad('1', $digitos, '0', STR_PAD_LEFT).') y no puede ser cero.');

            return;
        }

        if ($error = Cuenta::errorCodigoOcupado($padre->codigo_cuenta.$correlativo, $actual?->id)) {
            $validator->errors()->add('correlativo', $error);
        }
    }
}
