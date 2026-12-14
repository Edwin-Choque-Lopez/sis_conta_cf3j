<?php

namespace Database\Seeders;

use App\Models\Cuenta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Carga el plan de cuentas de la gestión 2026 desde database/seeders/data/plan_cuentas_2026.csv
// (generado a partir de "ULTIMO PLAN DE CUENTAS GESTION 2026.xlsx"; los separadores "XXX ... XXX"
// quedaron como agrupadores de nivel 5 y las cuentas que los seguían pasaron a nivel 6).
class PlanCuentasSeeder extends Seeder
{
    public function run(): void
    {
        $archivo = fopen(database_path('seeders/data/plan_cuentas_2026.csv'), 'r');
        fgetcsv($archivo, escape: ''); // encabezado

        DB::transaction(function () use ($archivo) {
            $ids = []; // codigo_cuenta => id, para enlazar cada cuenta con su padre

            // El CSV está ordenado por código, así que el padre siempre se crea antes que sus hijas
            while (($fila = fgetcsv($archivo, escape: '')) !== false) {
                [$codigo, $nombre, $nivel, $codigoPadre] = $fila;

                $cuenta = Cuenta::updateOrCreate(
                    ['codigo_cuenta' => $codigo],
                    [
                        'nombre_cuenta' => $nombre,
                        'nivel' => (int) $nivel,
                        'cuenta_padre_id' => $codigoPadre === '' ? null : $ids[$codigoPadre],
                    ],
                );

                $ids[$codigo] = $cuenta->id;
            }

            // Solo las hojas (sin subcuentas) aceptan movimientos; el nivel 1 nunca
            Cuenta::query()->update(['acepta_movimiento' => false]);
            Cuenta::query()
                ->where('nivel', '>', 1)
                ->whereDoesntHave('hijas')
                ->update(['acepta_movimiento' => true]);
        });

        fclose($archivo);
    }
}
