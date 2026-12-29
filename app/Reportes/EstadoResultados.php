<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Reportes\Concerns\LeeAsientos;
use Illuminate\Database\Eloquent\Builder;

// Estado de resultados del 1 de enero a una fecha de corte: ingresos y egresos con la estructura de iContab, sin los asientos de cierre
class EstadoResultados
{
    use LeeAsientos;

    // Clases que muestra
    private const INGRESOS = '4';

    private const EGRESOS = '5';

    // Base de los saldos de las cuentas
    public readonly SaldosCuentas $saldos;

    // Filas del estado, una vez calculadas
    private ?array $filas = null;

    // Los saldos se pueden compartir entre estados del mismo período
    public function __construct(public readonly Periodo $periodo, ?SaldosCuentas $cf3j_saldos = null)
    {
        $this->saldos = $cf3j_saldos ?? new SaldosCuentas($periodo);
    }

    // Cuentas con saldo en orden de código, con su nivel (1 a 5) y su importe en centavos
    public function filas(): array
    {
        return $this->filas ??= $this->saldos->arbol($this->saldos->acumulados(), [self::INGRESOS, self::EGRESOS]);
    }

    // Totales del pie; el resultado es negativo si hay pérdida
    public function totales(): array
    {
        $cf3j_clases = array_column($this->filas(), 'importe', 'codigo');
        $cf3j_ingresos = $cf3j_clases[self::INGRESOS] ?? 0;
        $cf3j_gastos = $cf3j_clases[self::EGRESOS] ?? 0;

        return ['ingresos' => $cf3j_ingresos, 'gastos' => $cf3j_gastos, 'resultado' => $cf3j_ingresos - $cf3j_gastos];
    }

    // Lo que se debe revisar antes de presentarlo
    public function avisos(): array
    {
        return array_values(array_filter([
            $this->avisoDolares($this->comprobantesConResultados()),
            $this->avisoCierreSinClase(),
        ]));
    }

    // Asientos que pasan ingresos o egresos a la cuenta del resultado sin la clase CIERRE: dejarían el estado en cero
    private function avisoCierreSinClase(): ?string
    {
        $cf3j_asientos = $this->comprobantesConResultados()
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->where('moneda', self::MONEDA)
            ->whereHas('detalles', fn (Builder $cf3j_lineas) => $cf3j_lineas->where('cuenta_id', $this->saldos->cuentaResultado()?->id))
            ->orderBy('fecha')->orderBy('id')
            ->get(['id', 'tipo_comprobante', 'mes', 'numero_correlativo']);

        return $cf3j_asientos->isEmpty() ? null
            : 'Parecen asientos de cierre, pero no tienen la clase «Cierre» y cambian este resultado: '
                .$cf3j_asientos->map(fn (Comprobante $cf3j_comprobante) => $cf3j_comprobante->numeroFormateado())->implode(', ').'.';
    }

    // Comprobantes hasta el corte, de cualquier estado y moneda, que no son de cierre y usan cuentas de ingresos o egresos
    private function comprobantesConResultados(): Builder
    {
        return Comprobante::query()
            ->where('gestion', $this->periodo->gestion)
            ->where('clase_asiento', '!=', 'CIERRE')
            ->whereDate('fecha', '<=', $this->periodo->hasta)
            ->whereHas('detalles', fn (Builder $cf3j_lineas) => $cf3j_lineas->whereIn('cuenta_id', $this->saldos->idsDeClases([self::INGRESOS, self::EGRESOS])));
    }
}
