<?php

namespace App\Models;

use Database\Factories\EntidadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Tercero de la empresa (persona o empresa); no se elimina, se desactiva
#[Table('entidades', timestamps: false)]
#[Fillable(['tipo_persona', 'tipo_entidad', 'nit_ci', 'razon_social', 'estado'])]
class Entidad extends Model
{
    /** @use HasFactory<EntidadFactory> */
    use HasFactory;

    // Persona natural o empresa: valor guardado => etiqueta
    public const TIPOS_PERSONA = [
        'NATURAL' => 'Persona natural',
        'JURIDICA' => 'Empresa (persona jurídica)',
    ];

    // Relación de la entidad con la empresa: valor guardado => etiqueta
    public const TIPOS_ENTIDAD = [
        'CLIENTE' => 'Cliente',
        'PROVEEDOR' => 'Proveedor',
        'PERSONAL' => 'Personal',
        'INSTITUCION' => 'Institución',
        'OTRO' => 'Otro',
    ];

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
        ];
    }

    // Comprobantes emitidos a nombre de la entidad
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }
}
