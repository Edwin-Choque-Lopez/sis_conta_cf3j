<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;

// Activar y desactivar: la pantalla envía el estado que quiere, para que una página antigua no haga lo contrario
trait CambiaEstado
{
    // ¿Ya está como lo pide la petición (estado = true o false)? Avisa, y el controlador no cambia nada. Sin «estado», se invierte el actual
    protected function yaTieneEstado(Request $cf3j_peticion, Model $cf3j_modelo): bool
    {
        if (! $cf3j_peticion->has('estado') || $cf3j_peticion->boolean('estado') !== $cf3j_modelo->estado) {
            return false;
        }

        Inertia::flash('error', $cf3j_modelo->estado
            ? 'No se cambió nada: ya estaba activo. Otra persona lo activó antes.'
            : 'No se cambió nada: ya estaba desactivado. Otra persona lo desactivó antes.');

        return true;
    }
}
