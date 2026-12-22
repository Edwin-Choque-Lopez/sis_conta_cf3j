<?php

namespace App\Models;

use Database\Factories\EntidadFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

// Tercero de la empresa (persona, empresa u otro, con CI o NIT); no se elimina, se desactiva
#[Table('entidades', timestamps: false)]
#[Fillable(['tipo_entidad', 'tipo_documento', 'nit_ci', 'razon_social', 'estado'])]
class Entidad extends Model
{
    /** @use HasFactory<EntidadFactory> */
    use HasFactory;

    // Tipo de entidad (filtro del listado): valor guardado => etiqueta
    public const TIPOS_ENTIDAD = [
        'PERSONA' => 'Persona',
        'EMPRESA' => 'Empresa',
        'OTRO' => 'Otro',
    ];

    // Documento de identificación: valor guardado => etiqueta
    public const TIPOS_DOCUMENTO = [
        'CI' => 'CI',
        'NIT' => 'NIT',
    ];

    // Documento fijo de cada tipo; solo OTRO deja elegir CI o NIT
    public const DOCUMENTO_POR_TIPO = [
        'PERSONA' => 'CI',
        'EMPRESA' => 'NIT',
    ];

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
        ];
    }

    // Entidad activa (Persona u Otro) con ese CI (para no registrarla también en Personal)
    public static function activaConCi(string $cf3j_ci): ?self
    {
        return static::query()->where('tipo_documento', 'CI')->where('nit_ci', $cf3j_ci)->where('estado', true)->first();
    }

    // Comprobantes emitidos a nombre de la entidad
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    // Documentos de identidad escaneados (CI o NIT), varios por entidad
    public function documentosIdentidad(): HasMany
    {
        return $this->hasMany(DocumentoIdentidad::class);
    }
}
