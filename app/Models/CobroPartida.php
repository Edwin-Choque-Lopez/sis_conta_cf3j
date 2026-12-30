<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// Cobro de una partida: qué comprobante la paga y con cuánto (una partida admite varios y un comprobante paga varias)
#[Table('cobros_partida', timestamps: false)]
#[Fillable(['partida_id', 'comprobante_id', 'monto', 'usuario_id', 'registrado_en'])]
class CobroPartida extends Model
{
    protected function casts(): array
    {
        return ['monto' => 'decimal:2', 'registrado_en' => 'datetime'];
    }

    public function partida(): BelongsTo
    {
        return $this->belongsTo(PartidaPorCobrar::class, 'partida_id');
    }

    public function comprobante(): BelongsTo
    {
        return $this->belongsTo(Comprobante::class);
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class);
    }

    // Solo los que cuentan: un comprobante anulado deja de cobrar
    public function scopeVigentes(Builder $cf3j_consulta): void
    {
        $cf3j_consulta->whereHas('comprobante', fn ($cf3j_comprobante) => $cf3j_comprobante->where('estado', Comprobante::ESTADO_VIGENTE));
    }
}
