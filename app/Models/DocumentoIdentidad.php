<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Documento de identidad escaneado de una entidad (CI o NIT); una entidad puede tener varios
#[Table('documentos_identidad_entidad', timestamps: false)]
#[Fillable(['entidad_id', 'usuario_id', 'tipo', 'ruta_archivo'])]
class DocumentoIdentidad extends Model
{
    // Tipos de documento que se escanean
    public const TIPOS = [
        'CI' => 'Cédula de identidad',
        'NIT' => 'NIT',
    ];

    // Disco privado (storage/app/private) y carpeta
    public const DISCO = 'local';

    public const CARPETA = 'entidades';

    // Tamaño máximo del PDF en kilobytes (10 MB)
    public const MAX_KB = 10240;

    // Entidad a la que identifica
    public function entidad(): BelongsTo
    {
        return $this->belongsTo(Entidad::class);
    }

    // Usuario que lo subió o reemplazó
    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }
}
