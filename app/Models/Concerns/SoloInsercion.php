<?php

namespace App\Models\Concerns;

use LogicException;

// Modelos que solo se insertan: Eloquent rechaza cambiarlos o borrarlos
trait SoloInsercion
{
    protected static function bootSoloInsercion(): void
    {
        $cf3j_rechazar = fn () => throw new LogicException('Los registros de auditoría no se modifican ni se eliminan.');

        static::updating($cf3j_rechazar);
        static::deleting($cf3j_rechazar);
    }
}
