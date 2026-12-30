<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

// Cuentas por cobrar que el contador eligió para el Estado de Cuenta
#[Table('cuentas_estado_cuenta', timestamps: false)]
#[Fillable(['cuenta_id'])]
class CuentaEstadoCuenta extends Model
{
    // Cuentas del reporte mientras nadie elija otras: clientes, a rendir personal y por cobrar al personal
    public const CODIGOS_INICIALES = ['1010201002', '1010201003', '1010205001'];

    // Grupos del activo exigible, a corto y a largo plazo: de aquí se eligen las cuentas
    public const GRUPOS = ['10102', '10201'];

    // La previsión para incobrables no es una deuda de nadie
    public const GRUPO_EXCLUIDO = '1020113';

    // Cuentas elegidas, por código
    public static function cuentas(): Collection
    {
        $cf3j_elegidas = static::query()->pluck('cuenta_id');

        return Cuenta::query()
            ->when($cf3j_elegidas->isEmpty(),
                fn ($cf3j_consulta) => $cf3j_consulta->whereIn('codigo_cuenta', self::CODIGOS_INICIALES),
                fn ($cf3j_consulta) => $cf3j_consulta->whereKey($cf3j_elegidas))
            ->orderBy('codigo_cuenta')
            ->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'estado']);
    }

    // Ids de las cuentas elegidas
    public static function ids(): array
    {
        return self::cuentas()->modelKeys();
    }

    // Cuentas que se pueden elegir: activas, de movimiento y del exigible, sin la previsión
    public static function elegibles(): Builder
    {
        return Cuenta::query()
            ->where('estado', true)
            ->where('acepta_movimiento', true)
            ->where(function ($cf3j_grupos) {
                foreach (self::GRUPOS as $cf3j_grupo) {
                    $cf3j_grupos->orWhere('codigo_cuenta', 'like', "{$cf3j_grupo}%");
                }
            })
            ->where('codigo_cuenta', 'not like', self::GRUPO_EXCLUIDO.'%')
            ->orderBy('codigo_cuenta');
    }
}
