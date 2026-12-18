<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Comprobante escaneado y firmado: un PDF por comprobante, guardado en el disco privado
#[Table('comprobantes_escaneados', timestamps: false)]
#[Fillable(['comprobante_id', 'usuario_id', 'ruta_archivo'])]
class ComprobanteEscaneado extends Model
{
    // Disco donde se guardan (storage/app/private: no se sirve directo desde public)
    public const DISCO = 'local';

    // Carpeta dentro del disco
    public const CARPETA = 'comprobantes';

    // Tamaño máximo del PDF en kilobytes (10 MB)
    public const MAX_KB = 10240;

    // Comprobante al que pertenece
    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    // Usuario que lo subió o reemplazó
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
