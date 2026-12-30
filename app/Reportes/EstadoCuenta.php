<?php

namespace App\Reportes;

use App\Models\Cuenta;
use App\Models\PartidaPorCobrar;
use App\Support\EnlacesPartidas;
use Illuminate\Support\Collection;

// Estado de Cuenta: las deudas con saldo al último día de un mes, por cuenta. Los importes van en centavos enteros
class EstadoCuenta
{
    // Cuentas con sus deudas, una vez calculadas
    private ?Collection $bloques = null;

    public function __construct(
        public readonly Periodo $periodo,
        public readonly Collection $cuentas, // las elegidas para emitir
    ) {}

    // Una entrada por cuenta: sus deudas pendientes, el total y su saldo en el Libro Mayor a la misma fecha
    public function bloques(): Collection
    {
        return $this->bloques ??= $this->calcularBloques();
    }

    // Solo las cuentas con algo por cobrar: las que salen impresas
    public function conSaldo(): Collection
    {
        return $this->bloques()->filter(fn (array $cf3j_bloque) => $cf3j_bloque['filas']->isNotEmpty())->values();
    }

    // Cantidad de deudas del reporte
    public function cantidadFilas(): int
    {
        return $this->bloques()->sum(fn (array $cf3j_bloque) => $cf3j_bloque['filas']->count());
    }

    // Lo que se debe revisar: comprobantes que cambiaron después de enlazarlos
    public function avisos(): array
    {
        return EnlacesPartidas::avisos($this->cuentas->pluck('id')->all());
    }

    // Movimientos de la gestión hasta el corte a los que les falta registrar la deuda o elegir qué se cobra
    public function sinEnlazar(): int
    {
        return EnlacesPartidas::pendientes($this->cuentas->pluck('id')->all(), [$this->periodo->gestion])
            ->whereDate('comprobantes.fecha', '<=', $this->periodo->hasta)
            ->toBase()->getCountForPagination();
    }

    private function calcularBloques(): Collection
    {
        $cf3j_hasta = $this->periodo->hasta->toDateString();
        $cf3j_partidas = PartidaPorCobrar::query()
            ->conSaldo($cf3j_hasta)->vigentes()->nacidasHasta($cf3j_hasta)->pendientes(true, $cf3j_hasta)
            ->whereIn('partidas_por_cobrar.cuenta_id', $this->cuentas->pluck('id'))
            ->with(['comprobante.entidad', 'comprobante.personal'])
            ->orderBy('fecha_documento')->orderBy('partidas_por_cobrar.id')
            ->get()->groupBy('cuenta_id');
        $cf3j_mayor = (new SaldosCuentas($this->periodo))->acumulados();

        return $this->cuentas->map(function (Cuenta $cf3j_cuenta) use ($cf3j_partidas, $cf3j_mayor) {
            $cf3j_filas = $cf3j_partidas->get($cf3j_cuenta->id, collect())->map(fn (PartidaPorCobrar $cf3j_partida) => [
                'id' => $cf3j_partida->id,
                'documento' => $cf3j_partida->textoDocumento(),
                'nombre' => $cf3j_partida->nombreDeudor(),
                'detalle' => $cf3j_partida->comprobante->glosa_general,
                'saldo' => $cf3j_partida->saldoCentavos(),
                'observaciones' => $cf3j_partida->observaciones ?? '',
            ])->values();
            $cf3j_total = $cf3j_filas->sum('saldo');
            $cf3j_enMayor = $cf3j_mayor[$cf3j_cuenta->id] ?? 0;

            return [
                'id' => $cf3j_cuenta->id,
                'codigo' => $cf3j_cuenta->codigo_cuenta,
                'nombre' => $cf3j_cuenta->nombre_cuenta,
                'filas' => $cf3j_filas,
                'total' => $cf3j_total,
                'mayor' => $cf3j_enMayor,
                'diferencia' => $cf3j_total - $cf3j_enMayor,
            ];
        })->values();
    }
}
