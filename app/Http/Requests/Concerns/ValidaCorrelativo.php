<?php

namespace App\Http\Requests\Concerns;

use App\Models\Cuenta;
use Illuminate\Validation\Validator;

// Valida el correlativo que el usuario escribe para el código de una cuenta (crear y editar)
trait ValidaCorrelativo
{
    // Exactamente los dígitos del nivel, dentro de los correlativos que admite el padre y sin repetir el código de otra cuenta
    protected function validarCorrelativo(Validator $cf3j_validador, Cuenta $cf3j_cuentaPadre, ?Cuenta $cf3j_cuentaActual = null): void
    {
        $cf3j_correlativo = $this->input('correlativo');
        $cf3j_digitos = Cuenta::DIGITOS_POR_NIVEL[$cf3j_cuentaPadre->nivel + 1] ?? null;

        if ($cf3j_correlativo === null || $cf3j_correlativo === '' || $cf3j_digitos === null) {
            return;
        }

        if (! is_string($cf3j_correlativo) || ! preg_match('/^\d{'.$cf3j_digitos.'}$/', $cf3j_correlativo) || (int) $cf3j_correlativo === 0) {
            $cf3j_validador->errors()->add('correlativo', "El correlativo debe tener exactamente {$cf3j_digitos} dígitos (por ejemplo, "
                .str_pad('1', $cf3j_digitos, '0', STR_PAD_LEFT).') y no puede ser cero.');

            return;
        }

        // Nivel 5: 001 a 099 o 100 … 900; nivel 6: dentro del bloque del padre
        if ($cf3j_error = $cf3j_cuentaPadre->errorCorrelativo((int) $cf3j_correlativo)) {
            $cf3j_validador->errors()->add('correlativo', $cf3j_error);

            return;
        }

        if ($cf3j_error = Cuenta::errorCodigoOcupado($cf3j_cuentaPadre->codigoHijo($cf3j_correlativo), $cf3j_cuentaActual?->id)) {
            $cf3j_validador->errors()->add('correlativo', $cf3j_error);
        }
    }
}
