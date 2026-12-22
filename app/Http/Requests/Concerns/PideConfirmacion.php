<?php

namespace App\Http\Requests\Concerns;

use Illuminate\Validation\Validator;

// Avisos que el usuario debe aceptar antes de guardar: llegan a Vue como el error «confirmacion» y, si acepta,
// el formulario se reenvía con confirmado = true (composables/useGuardado.js)
trait PideConfirmacion
{
    // Agrega el aviso solo si todo lo demás es válido y todavía no se aceptó ($cf3j_aviso devuelve el texto o null)
    protected function pedirConfirmacion(Validator $cf3j_validador, callable $cf3j_aviso): void
    {
        if ($cf3j_validador->errors()->isNotEmpty() || $this->boolean('confirmado')) {
            return;
        }

        if ($cf3j_texto = $cf3j_aviso()) {
            $cf3j_validador->errors()->add('confirmacion', $cf3j_texto);
        }
    }
}
