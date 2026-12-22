<?php

namespace App\Models;

use Database\Factories\PersonalFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Personal del Campo Ferial (puede tener una cuenta de acceso en la tabla usuarios)
#[Table('personal', timestamps: false)]
#[Fillable(['ci', 'nombres', 'apellidos', 'cargo', 'estado'])]
class Personal extends Model
{
    /** @use HasFactory<PersonalFactory> */
    use HasFactory;

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
        ];
    }

    // Cuenta de acceso del personal (si se le creó una)
    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class);
    }

    // Comprobantes emitidos a nombre del personal
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    // Persona activa con ese CI (para no registrarla también como entidad)
    public static function activoConCi(string $cf3j_ci): ?self
    {
        return static::query()->where('ci', $cf3j_ci)->where('estado', true)->first();
    }

    // Nombres y apellidos juntos
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->nombres} {$this->apellidos}"));
    }
}
