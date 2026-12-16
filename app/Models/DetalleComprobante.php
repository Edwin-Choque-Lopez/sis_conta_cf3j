<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Línea de un comprobante: una cuenta de movimiento con un monto al debe o al haber
#[Table('detalle_comprobantes', timestamps: false)]
#[Fillable(['comprobante_id', 'cuenta_id', 'orden', 'glosa_linea', 'debe', 'haber'])]
class DetalleComprobante extends Model
{
    // Los montos llegan como texto exacto ("1050.00"), nunca como float
    protected function casts(): array
    {
        return [
            'orden' => 'integer',
            'debe' => 'decimal:2',
            'haber' => 'decimal:2',
        ];
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class);
    }
}
