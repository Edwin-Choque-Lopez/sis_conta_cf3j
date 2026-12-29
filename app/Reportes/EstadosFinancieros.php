<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Gestion;

// Los cuatro estados financieros de una gestión completa, con los mismos saldos y los controles que los relacionan (para el archivo del SIAT)
class EstadosFinancieros
{
    public readonly Periodo $periodo;

    public readonly BalanceGeneral $balance;

    public readonly EstadoResultados $resultados;

    public readonly EvolucionPatrimonio $evolucion;

    public readonly FlujoEfectivo $flujo;

    public function __construct(public readonly int $gestion)
    {
        $this->periodo = Periodo::gestionCompleta($gestion);
        $cf3j_saldos = new SaldosCuentas($this->periodo);
        $this->balance = new BalanceGeneral($this->periodo, $cf3j_saldos);
        $this->resultados = new EstadoResultados($this->periodo, $cf3j_saldos);
        $this->evolucion = new EvolucionPatrimonio($this->periodo, $cf3j_saldos);
        $this->flujo = new FlujoEfectivo($this->periodo, $cf3j_saldos);
    }

    // Gestión elegida si es visible; si no, la anterior (la que se presenta) o la actual cuando la anterior no tiene comprobantes
    public static function gestionElegida(string $cf3j_gestion): int
    {
        if (ctype_digit($cf3j_gestion) && Gestion::esVisible((int) $cf3j_gestion)) {
            return (int) $cf3j_gestion;
        }

        return self::tieneComprobantes(Gestion::anioAnterior()) ? Gestion::anioAnterior() : Gestion::anioActual();
    }

    // Un control por estado: su importe y el de otro cálculo o estado, que deben ser iguales
    public function controles(): array
    {
        $cf3j_saldos = $this->balance->saldos;
        $cf3j_totales = $this->balance->totales();
        $cf3j_patrimonio = array_sum($cf3j_saldos->agrupados($cf3j_saldos->finales(), ['3'], 1));
        $cf3j_sinResultado = array_sum($cf3j_saldos->agrupados($cf3j_saldos->acumulados(), ['3'], 1));

        return array_map(fn (array $cf3j_control) => [...$cf3j_control, 'cuadra' => $cf3j_control['importe'] === $cf3j_control['comparado']], [
            ['hoja' => 'BG', 'texto' => 'El activo es igual al pasivo más el patrimonio', 'importe' => $cf3j_totales['activo'], 'comparado' => $cf3j_totales['pasivo_patrimonio']],
            ['hoja' => 'ER', 'texto' => 'El resultado de la gestión es el que suma el patrimonio del balance', 'importe' => $this->resultados->totales()['resultado'], 'comparado' => $cf3j_patrimonio - $cf3j_sinResultado],
            ['hoja' => 'EEP', 'texto' => 'El saldo final es el patrimonio del balance', 'importe' => $this->evolucion->total(), 'comparado' => $cf3j_patrimonio],
            ['hoja' => 'EFE', 'texto' => 'El efectivo final es el de las cuentas de efectivo del balance', 'importe' => $this->flujo->totales()['final'], 'comparado' => $this->flujo->efectivoEnBalance()],
        ]);
    }

    // Lo que se debe revisar antes de presentarlos: el estado de la gestión y los avisos de los cuatro, sin repetir
    public function avisos(): array
    {
        return array_values(array_unique(array_filter([
            $this->avisoGestion(),
            ...$this->balance->avisos(),
            ...$this->resultados->avisos(),
            ...$this->evolucion->avisos(),
            ...$this->flujo->avisos(),
        ])));
    }

    // Una gestión sin comprobantes, que no terminó o que sigue abierta todavía no está lista
    private function avisoGestion(): ?string
    {
        return match (true) {
            ! self::tieneComprobantes($this->gestion) => "La gestión {$this->gestion} no tiene comprobantes.",
            now()->startOfDay()->lt($this->periodo->hasta) => "La gestión {$this->gestion} termina el 31 de diciembre: el archivo todavía no tiene todos sus movimientos.",
            ! Gestion::estaCerrada($this->gestion) => "La gestión {$this->gestion} sigue abierta: sus comprobantes todavía pueden cambiar.",
            default => null,
        };
    }

    private static function tieneComprobantes(int $cf3j_anio): bool
    {
        return Comprobante::query()->where('gestion', $cf3j_anio)->where('estado', Comprobante::ESTADO_VIGENTE)->exists();
    }
}
