<?php

namespace App\Reportes;

use App\Models\Cuenta;

// Estado de flujo de efectivo (método indirecto): la variación de cada cuenta de activo, pasivo y patrimonio entre el inicio de la gestión y el corte,
// en la actividad de su clasificación. El efecto en el efectivo es positivo cuando aumenta el saldo acreedor de la cuenta, sea de la clase que sea
class FlujoEfectivo
{
    // Actividades que explican la variación del efectivo, en el orden de los totales
    public const ACTIVIDADES = ['OPERACION', 'INVERSION', 'FINANCIACION'];

    private const EFECTIVO = 'EFECTIVO';

    // Cuenta que recibe el resultado de las gestiones anteriores
    public const CUENTA_ACUMULADOS = '3010301001';

    // Base de los saldos de las cuentas
    public readonly SaldosCuentas $saldos;

    // Filas y efectivo al inicio y al corte, una vez calculados
    private ?array $filas = null;

    private int $efectivoInicial = 0;

    private int $efectivoFinal = 0;

    // Los saldos se pueden compartir entre estados del mismo período
    public function __construct(public readonly Periodo $periodo, ?SaldosCuentas $cf3j_saldos = null)
    {
        $this->saldos = $cf3j_saldos ?? new SaldosCuentas($periodo);
    }

    // Cuentas que variaron, primero el resultado de la gestión y después por código: saldos en su sentido y efecto en el efectivo, en centavos
    public function filas(): array
    {
        $this->calcular();

        return $this->filas;
    }

    // Totales por actividad, diferencia de la gestión y efectivo al inicio y al final
    public function totales(): array
    {
        $cf3j_actividades = array_map(
            fn (string $cf3j_actividad) => collect($this->filas())->where('clasificacion', $cf3j_actividad)->sum('efecto'),
            array_combine(self::ACTIVIDADES, self::ACTIVIDADES),
        );
        $cf3j_diferencia = array_sum($cf3j_actividades);

        return [
            'operacion' => $cf3j_actividades['OPERACION'],
            'inversion' => $cf3j_actividades['INVERSION'],
            'financiacion' => $cf3j_actividades['FINANCIACION'],
            'diferencia' => $cf3j_diferencia,
            'inicial' => $this->efectivoInicial,
            'final' => $this->efectivoInicial + $cf3j_diferencia,
        ];
    }

    // ¿El efectivo final es el saldo de las cuentas de efectivo en el balance general?
    public function cuadra(): bool
    {
        return $this->totales()['final'] === $this->efectivoEnBalance();
    }

    // Saldo al corte de las cuentas de efectivo
    public function efectivoEnBalance(): int
    {
        $this->calcular();

        return $this->efectivoFinal;
    }

    // Lo que se debe revisar antes de presentarlo
    public function avisos(): array
    {
        $cf3j_sinClasificar = collect($this->filas())->whereNull('clasificacion')->pluck('codigo');

        return [
            ...$this->saldos->avisos(),
            ...($cf3j_sinClasificar->isEmpty() ? [] : ['Cuentas sin clasificación de flujo de efectivo, que no suman en ninguna actividad: '.$cf3j_sinClasificar->implode(', ').'.']),
        ];
    }

    private function calcular(): void
    {
        if ($this->filas !== null) {
            return;
        }

        $cf3j_iniciales = $this->saldos->iniciales();
        $cf3j_finales = $this->saldos->finales();
        $cf3j_cuentaResultado = $this->saldos->cuentaResultado();
        $cf3j_resultado = $this->saldos->resultado();
        $cf3j_cuentas = [];

        foreach ($this->saldos->idsDeClases(SaldosCuentas::RAICES_DE_BALANCE) as $cf3j_id) {
            $cf3j_cuentas[$cf3j_id] = [$cf3j_iniciales[$cf3j_id] ?? 0, $cf3j_finales[$cf3j_id] ?? 0];
        }

        // El resultado de gestiones anteriores que sigue en la cuenta de la utilidad va con los resultados acumulados: así su traspaso no es un
        // flujo, y lo que se retire o reparta queda en la clasificación de esa cuenta (financiación)
        $cf3j_anteriores = [0, 0];
        if ($cf3j_cuentaResultado !== null) {
            $cf3j_anteriores = $cf3j_cuentas[$cf3j_cuentaResultado->id];
            $cf3j_anteriores[1] += $cf3j_resultado;
            unset($cf3j_cuentas[$cf3j_cuentaResultado->id]);
        }
        $cf3j_acumulados = $this->saldos->cuentaPorCodigo(self::CUENTA_ACUMULADOS);
        if ($cf3j_acumulados !== null) {
            $cf3j_cuentas[$cf3j_acumulados->id][0] += $cf3j_anteriores[0];
            $cf3j_cuentas[$cf3j_acumulados->id][1] += $cf3j_anteriores[1];
        }

        $this->filas = [];
        foreach ($cf3j_cuentas as $cf3j_id => [$cf3j_anterior, $cf3j_actual]) {
            $cf3j_cuenta = $this->saldos->cuenta($cf3j_id);

            if ($cf3j_cuenta->flujo_efectivo === self::EFECTIVO) {
                $this->efectivoInicial += $cf3j_anterior;
                $this->efectivoFinal += $cf3j_actual;
            } elseif ($cf3j_anterior !== $cf3j_actual) {
                $this->filas[] = $this->fila($cf3j_cuenta, $cf3j_anterior, $cf3j_actual, $cf3j_id !== $cf3j_acumulados?->id);
            }
        }
        usort($this->filas, fn (array $cf3j_una, array $cf3j_otra) => strcmp($cf3j_una['codigo'], $cf3j_otra['codigo']));

        // Sin la cuenta de resultados acumulados, lo de gestiones anteriores se muestra con la cuenta de la utilidad
        if ($cf3j_acumulados === null && $cf3j_anteriores[0] !== $cf3j_anteriores[1]) {
            array_unshift($this->filas, [
                ...$this->fila($cf3j_cuentaResultado, $cf3j_anteriores[0], $cf3j_anteriores[1], false),
                'id' => 0, 'nombre' => 'RESULTADOS DE GESTIONES ANTERIORES', 'clasificacion' => 'FINANCIACION',
            ]);
        }
        if ($cf3j_cuentaResultado !== null && $cf3j_resultado !== 0) {
            array_unshift($this->filas, $this->fila($cf3j_cuentaResultado, 0, -$cf3j_resultado, false));
        }
    }

    // Fila de una cuenta con sus saldos (debe - haber en centavos) al inicio y al corte
    private function fila(Cuenta $cf3j_cuenta, int $cf3j_anterior, int $cf3j_actual, bool $cf3j_conMayor): array
    {
        $cf3j_saldoAnterior = $this->saldos->importe($cf3j_cuenta->id, $cf3j_anterior);
        $cf3j_saldoActual = $this->saldos->importe($cf3j_cuenta->id, $cf3j_actual);

        return [
            'id' => $cf3j_cuenta->id,
            'codigo' => $cf3j_cuenta->codigo_cuenta,
            'nombre' => $cf3j_cuenta->nombre_cuenta,
            'clasificacion' => $cf3j_cuenta->flujo_efectivo,
            // Compara los saldos como se ven en el balance: una regularizadora de activo que crece "disminuye", porque su saldo es negativo
            'variacion' => $cf3j_saldoActual > $cf3j_saldoAnterior ? 'AUMENTO' : 'DISMINUCION',
            'anterior' => $cf3j_saldoAnterior,
            'actual' => $cf3j_saldoActual,
            // Más saldo acreedor es más efectivo y más saldo deudor es menos
            'efecto' => $cf3j_anterior - $cf3j_actual,
            // ¿Sus saldos son los mismos del Libro Mayor?
            'mayor' => $cf3j_conMayor,
        ];
    }
}
