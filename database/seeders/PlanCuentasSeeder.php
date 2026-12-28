<?php

namespace Database\Seeders;

use App\Models\Cuenta;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

// Carga el plan de cuentas de la gestión 2026 desde database/seeders/data/plan_cuentas_2026.csv
// (generado a partir de "ULTIMO PLAN DE CUENTAS GESTION 2026.xlsx"; los separadores "XXX ... XXX"
// quedaron como agrupadores de nivel 5 con correlativo 100, 200 … y las cuentas que los seguían pasaron a nivel 6 con su bloque: 101, 102 …).
class PlanCuentasSeeder extends Seeder
{
    public function run(): void
    {
        // El plan inicial se carga una sola vez; después lo administra el usuario (códigos y nombres editados)
        if (Cuenta::query()->exists()) {
            $this->command?->warn('El plan de cuentas ya tiene datos: no se vuelve a cargar.');

            return;
        }

        $cf3j_archivo = fopen(database_path('seeders/data/plan_cuentas_2026.csv'), 'r');
        fgetcsv($cf3j_archivo, escape: ''); // encabezado

        DB::transaction(function () use ($cf3j_archivo) {
            $cf3j_idsPorCodigo = []; // codigo_cuenta => id, para enlazar cada cuenta con su padre

            // El CSV está ordenado por código, así que el padre siempre se crea antes que sus hijas
            while (($cf3j_fila = fgetcsv($cf3j_archivo, escape: '')) !== false) {
                [$cf3j_codigo, $cf3j_nombre, $cf3j_nivel, $cf3j_codigoPadre, $cf3j_flujo] = $cf3j_fila;

                $cf3j_cuenta = Cuenta::updateOrCreate(
                    ['codigo_cuenta' => $cf3j_codigo],
                    [
                        'nombre_cuenta' => $cf3j_nombre,
                        'nivel' => (int) $cf3j_nivel,
                        'cuenta_padre_id' => $cf3j_codigoPadre === '' ? null : $cf3j_idsPorCodigo[$cf3j_codigoPadre],
                        'flujo_efectivo' => $cf3j_flujo === '' ? null : $cf3j_flujo,
                    ],
                );

                $cf3j_idsPorCodigo[$cf3j_codigo] = $cf3j_cuenta->id;
            }

            // Solo las hojas (sin subcuentas) aceptan movimientos; el nivel 1 y los padres de bloque nunca
            Cuenta::query()->update(['acepta_movimiento' => false]);
            Cuenta::query()
                ->whereKey(Cuenta::query()->whereDoesntHave('hijas')->get()
                    ->filter(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->puedeAceptarMovimientos())->modelKeys())
                ->update(['acepta_movimiento' => true]);
        });

        fclose($cf3j_archivo);
    }
}
