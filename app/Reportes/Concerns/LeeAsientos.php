<?php

namespace App\Reportes\Concerns;

use App\Models\Comprobante;
use App\Models\DetalleComprobante;
use App\Reportes\Periodo;
use Illuminate\Database\Eloquent\Builder;

// Lo común de los reportes: líneas que suman, moneda del reporte, orden de los asientos y aviso de los comprobantes en dólares
trait LeeAsientos
{
    // Moneda del reporte: los comprobantes en otra moneda no se suman hasta definir su conversión
    public const MONEDA = 'BOB';

    // Líneas vigentes en bolivianos desde el inicio de la gestión hasta el final del período (con el asiento de apertura)
    protected function lineasVigentes(Periodo $cf3j_periodo): Builder
    {
        return DetalleComprobante::query()
            ->join('comprobantes', 'comprobantes.id', '=', 'detalle_comprobantes.comprobante_id')
            ->where('comprobantes.gestion', $cf3j_periodo->gestion)
            ->where('comprobantes.moneda', self::MONEDA)
            ->where('comprobantes.estado', Comprobante::ESTADO_VIGENTE)
            ->whereDate('comprobantes.fecha', '<=', $cf3j_periodo->hasta);
    }

    // Suma exacta de una columna de montos en centavos enteros: la hace la base y no depende de si guarda decimales (MariaDB) o flotantes (SQLite)
    protected function sumaCentavos(string $cf3j_columna): string
    {
        return "sum(cast(round(detalle_comprobantes.{$cf3j_columna} * 100) as integer)) as {$cf3j_columna}";
    }

    // Debe y haber de cada cuenta en centavos y su cantidad de líneas: [cuenta_id => ['debe', 'haber', 'movimientos']]
    protected function sumarPorCuenta(Builder $cf3j_lineas): array
    {
        return $cf3j_lineas->toBase()
            ->groupBy('detalle_comprobantes.cuenta_id')
            ->selectRaw("detalle_comprobantes.cuenta_id, {$this->sumaCentavos('debe')}, {$this->sumaCentavos('haber')}, count(*) as movimientos")
            ->get()
            ->mapWithKeys(fn (object $cf3j_suma) => [(int) $cf3j_suma->cuenta_id => [
                'debe' => (int) $cf3j_suma->debe,
                'haber' => (int) $cf3j_suma->haber,
                'movimientos' => (int) $cf3j_suma->movimientos,
            ]])
            ->all();
    }

    // Orden de los asientos: por fecha; en la misma, la apertura primero y el cierre al final, y después como en el Nro. Doc.
    protected function ordenar(Builder $cf3j_consulta): Builder
    {
        return $cf3j_consulta
            ->orderBy('comprobantes.fecha')
            ->orderByRaw("case comprobantes.clase_asiento when 'APERTURA' then 0 when 'CIERRE' then 2 else 1 end")
            ->orderByRaw("case comprobantes.tipo_comprobante when 'INGRESO' then 1 when 'EGRESO' then 2 else 3 end")
            ->orderBy('comprobantes.numero_correlativo')
            ->orderBy('comprobantes.id');
    }

    // Aviso con los comprobantes vigentes en dólares de la consulta, que el reporte no incluye; null si no hay
    protected function avisoDolares(Builder $cf3j_comprobantes): ?string
    {
        $cf3j_excluidos = $cf3j_comprobantes
            ->where('moneda', '!=', self::MONEDA)
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->orderBy('fecha')->orderBy('id')
            ->get(['id', 'tipo_comprobante', 'mes', 'numero_correlativo']);

        if ($cf3j_excluidos->isEmpty()) {
            return null;
        }

        // Se nombran hasta cinco; del resto, solo cuántos son
        $cf3j_lista = $cf3j_excluidos->take(5)->map(fn (Comprobante $cf3j_comprobante) => $cf3j_comprobante->numeroFormateado())->implode(', ');
        $cf3j_resto = $cf3j_excluidos->count() - 5;

        return ($cf3j_excluidos->count() === 1 ? 'No incluye 1 comprobante en dólares: ' : "No incluye {$cf3j_excluidos->count()} comprobantes en dólares: ")
            .$cf3j_lista.($cf3j_resto > 0 ? " y {$cf3j_resto} más" : '').'.';
    }
}
