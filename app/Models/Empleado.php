<?php

namespace App\Models;

use Database\Factories\EmpleadoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

// Empleado del Campo Ferial (puede tener una cuenta de acceso en la tabla usuarios)
#[Table('empleados', timestamps: false)]
#[Fillable(['ci', 'nombres', 'apellidos', 'cargo', 'estado'])]
class Empleado extends Model
{
    /** @use HasFactory<EmpleadoFactory> */
    use HasFactory;

    // Conversión de tipos de las columnas
    protected function casts(): array
    {
        return [
            'estado' => 'boolean',
        ];
    }

    // Cuenta de acceso del empleado (si se le creó una)
    public function usuario(): HasOne
    {
        return $this->hasOne(Usuario::class);
    }

    // Comprobantes emitidos a nombre del empleado
    public function comprobantes(): HasMany
    {
        return $this->hasMany(Comprobante::class);
    }

    // Nombres y apellidos juntos
    protected function nombreCompleto(): Attribute
    {
        return Attribute::get(fn () => trim("{$this->nombres} {$this->apellidos}"));
    }
}
