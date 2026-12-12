<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

// [EJEMPLO] Modelo del plan de cuentas; #[Table] fija el nombre de la tabla (útil en español: Proveedor → 'proveedores')
#[Table('cuentas')]
#[Fillable(['codigo', 'nombre', 'tipo', 'nivel', 'cuenta_padre_id', 'es_de_movimiento', 'activo'])]
class Cuenta extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'nivel' => 'integer',
            'es_de_movimiento' => 'boolean',
            'activo' => 'boolean',
        ];
    }

    /**
     * Cuenta de nivel superior.
     *
     * @return BelongsTo<Cuenta, $this>
     */
    public function padre(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'cuenta_padre_id');
    }

    /**
     * Subcuentas.
     *
     * @return HasMany<Cuenta, $this>
     */
    public function hijas(): HasMany
    {
        return $this->hasMany(Cuenta::class, 'cuenta_padre_id');
    }
}
