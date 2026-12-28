<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Reportes\Concerns\LeeAsientos;
use App\Support\Montos;
use Illuminate\Support\Collection;

// Base de los estados financieros: saldo de cada cuenta a una fecha de corte, desde el 1 de enero y sin los asientos de cierre.
// Los saldos por cuenta son debe - haber en centavos: positivo es deudor y negativo es acreedor
class SaldosCuentas
{
    use LeeAsientos;

    // Clases que aumentan con el debe (activo y egresos); las demás aumentan con el haber
    public const RAICES_DEUDORAS = ['1', '5'];

    // Clases cuyos saldos pasan de una gestión a la siguiente
    public const RAICES_DE_BALANCE = ['1', '2', '3'];

    // Cuenta de movimiento que recibe el resultado de la gestión
    public const CUENTA_RESULTADO = '3010401001';

    // Nivel con el que salen las cuentas de movimiento en los estados: el 5 y el 6 van juntos bajo su cuenta de nivel 4
    public const NIVEL_MOVIMIENTO = 5;

    // Resultados ya calculados
    private ?Collection $cuentas = null;

    private ?array $iniciales = null;

    private ?array $movimientos = null;

    private ?bool $conApertura = null;

    public function __construct(public readonly Periodo $periodo) {}

    // Saldos al 1 de enero: los del asiento de apertura o, si no existe, los finales de la gestión anterior
    public function iniciales(): array
    {
        return $this->iniciales ??= match (true) {
            $this->tieneApertura() => $this->sumar(fn ($cf3j_lineas) => $cf3j_lineas->where('comprobantes.clase_asiento', 'APERTURA')),
            $this->hayGestionesAnteriores() => (new self(Periodo::gestionCompleta($this->periodo->gestion - 1)))->finales(),
            default => [],
        };
    }

    // Movimiento de cada cuenta en la gestión hasta el corte, sin la apertura ni el cierre
    public function movimientos(): array
    {
        return $this->movimientos ??= $this->sumar(fn ($cf3j_lineas) => $cf3j_lineas->whereNotIn('comprobantes.clase_asiento', ['APERTURA', 'CIERRE']));
    }

    // Saldos al corte de activo, pasivo y patrimonio, con el resultado de la gestión en su cuenta
    public function finales(): array
    {
        $cf3j_saldos = array_filter(
            $this->acumulados(),
            fn (int $cf3j_id) => in_array($this->raiz($cf3j_id), self::RAICES_DE_BALANCE, true),
            ARRAY_FILTER_USE_KEY,
        );

        if ($cf3j_cuenta = $this->cuentaResultado()) {
            $cf3j_saldos[$cf3j_cuenta->id] = ($cf3j_saldos[$cf3j_cuenta->id] ?? 0) - $this->resultado();
        }

        return $cf3j_saldos;
    }

    // Saldo de cada cuenta al corte, de todas las clases y sin trasladar el resultado
    public function acumulados(): array
    {
        $cf3j_saldos = $this->iniciales();

        foreach ($this->movimientos() as $cf3j_id => $cf3j_importe) {
            $cf3j_saldos[$cf3j_id] = ($cf3j_saldos[$cf3j_id] ?? 0) + $cf3j_importe;
        }

        return $cf3j_saldos;
    }

    // Ingresos menos egresos de la gestión hasta el corte: positivo es utilidad y negativo es pérdida
    public function resultado(): int
    {
        $cf3j_resultado = 0;

        foreach ($this->acumulados() as $cf3j_id => $cf3j_saldo) {
            $cf3j_resultado -= in_array($this->raiz($cf3j_id), self::RAICES_DE_BALANCE, true) ? 0 : $cf3j_saldo;
        }

        return $cf3j_resultado;
    }

    // Cuenta donde se muestra el resultado; null si ya no existe en el plan
    public function cuentaResultado(): ?Cuenta
    {
        return $this->cuentaPorCodigo(self::CUENTA_RESULTADO);
    }

    // Una cuenta del plan por su código; null si no existe
    public function cuentaPorCodigo(string $cf3j_codigo): ?Cuenta
    {
        return $this->cuentas()->firstWhere('codigo_cuenta', $cf3j_codigo);
    }

    // Saldo (debe - haber) de una cuenta como se muestra en los estados: positivo cuando está de su lado
    public function importe(int $cf3j_id, int $cf3j_saldo): int
    {
        return $this->enSuSentido($this->raiz($cf3j_id), $cf3j_saldo);
    }

    // Ids de todas las cuentas de unas clases (nivel 1)
    public function idsDeClases(array $cf3j_raices): array
    {
        return $this->cuentas()->keys()->filter(fn (int $cf3j_id) => in_array($this->raiz($cf3j_id), $cf3j_raices, true))->values()->all();
    }

    // Filas en orden de código: los niveles 1 a 4 con su total y, debajo, solo las cuentas de movimiento con saldo.
    // Los padres de bloque (100, 200 … 900) se omiten, porque su importe ya está en sus subcuentas
    public function arbol(array $cf3j_saldos, array $cf3j_raices): array
    {
        $cf3j_filas = [];

        foreach ($cf3j_saldos as $cf3j_id => $cf3j_saldo) {
            $cf3j_raiz = $this->raiz($cf3j_id);

            if ($cf3j_saldo === 0 || ! in_array($cf3j_raiz, $cf3j_raices, true)) {
                continue;
            }

            $cf3j_importe = $this->enSuSentido($cf3j_raiz, $cf3j_saldo);
            $cf3j_cuenta = $this->cuentas()[$cf3j_id];
            $this->sumarFila($cf3j_filas, $cf3j_cuenta, $cf3j_importe, true);

            // La jerarquía sale siempre de cuenta_padre_id y nivel, nunca del código
            while ($cf3j_cuenta->cuenta_padre_id !== null) {
                $cf3j_cuenta = $this->cuentas()[$cf3j_cuenta->cuenta_padre_id];

                if ($cf3j_cuenta->nivel < self::NIVEL_MOVIMIENTO) {
                    $this->sumarFila($cf3j_filas, $cf3j_cuenta, $cf3j_importe, false);
                }
            }
        }

        ksort($cf3j_filas, SORT_STRING);

        return array_values($cf3j_filas);
    }

    // Saldos de unas clases sumados en su cuenta del nivel indicado (o en la propia, si es menos detallada): id => importe en su sentido
    public function agrupados(array $cf3j_saldos, array $cf3j_raices, int $cf3j_nivel): array
    {
        $cf3j_sumas = [];

        foreach ($cf3j_saldos as $cf3j_id => $cf3j_saldo) {
            $cf3j_raiz = $this->raiz($cf3j_id);

            if (! in_array($cf3j_raiz, $cf3j_raices, true)) {
                continue;
            }

            $cf3j_cuenta = $this->cuenta($cf3j_id);
            while ($cf3j_cuenta->nivel > $cf3j_nivel) {
                $cf3j_cuenta = $this->cuenta($cf3j_cuenta->cuenta_padre_id);
            }
            $cf3j_sumas[$cf3j_cuenta->id] = ($cf3j_sumas[$cf3j_cuenta->id] ?? 0) + $this->enSuSentido($cf3j_raiz, $cf3j_saldo);
        }

        return $cf3j_sumas;
    }

    // Una cuenta del plan por su id
    public function cuenta(int $cf3j_id): Cuenta
    {
        return $this->cuentas()[$cf3j_id];
    }

    // Lo que se debe revisar antes de presentar un estado
    public function avisos(): array
    {
        return array_values(array_filter([
            $this->avisoDolares(Comprobante::query()
                ->where('gestion', $this->periodo->gestion)
                ->where('clase_asiento', '!=', 'CIERRE')
                ->whereDate('fecha', '<=', $this->periodo->hasta)),
            ! $this->tieneApertura() && $this->iniciales() !== []
                ? "La gestión {$this->periodo->gestion} no tiene asiento de apertura: se usaron los saldos al 31 de diciembre de ".($this->periodo->gestion - 1).'.'
                : null,
            $this->cuentaResultado() === null && $this->resultado() !== 0
                ? 'No existe la cuenta '.self::CUENTA_RESULTADO.' (Utilidad de la gestión): el resultado no se puede mostrar en el patrimonio.'
                : null,
        ]));
    }

    // ¿Hay un asiento de apertura vigente hasta el corte?
    public function tieneApertura(): bool
    {
        return $this->conApertura ??= $this->lineasVigentes($this->periodo)->where('comprobantes.clase_asiento', 'APERTURA')->exists();
    }

    // Saldo positivo cuando la cuenta está de su lado: deudor en activo y egresos, acreedor en las demás
    private function enSuSentido(string $cf3j_raiz, int $cf3j_saldo): int
    {
        return in_array($cf3j_raiz, self::RAICES_DEUDORAS, true) ? $cf3j_saldo : -$cf3j_saldo;
    }

    // Suma un importe a la fila de la cuenta; la crea si todavía no está
    private function sumarFila(array &$cf3j_filas, Cuenta $cf3j_cuenta, int $cf3j_importe, bool $cf3j_esMovimiento): void
    {
        // Los códigos se guardan con un prefijo: PHP convertiría "101" en un entero y cambiaría el orden
        $cf3j_filas['c'.$cf3j_cuenta->codigo_cuenta] ??= [
            'id' => $cf3j_cuenta->id,
            'codigo' => $cf3j_cuenta->codigo_cuenta,
            'nombre' => $cf3j_cuenta->nombre_cuenta,
            'nivel' => min($cf3j_cuenta->nivel, self::NIVEL_MOVIMIENTO),
            'movimiento' => $cf3j_esMovimiento,
            'importe' => 0,
        ];
        $cf3j_filas['c'.$cf3j_cuenta->codigo_cuenta]['importe'] += $cf3j_importe;
    }

    // Debe menos haber de cada cuenta en las líneas elegidas, sumado en PHP con centavos enteros
    private function sumar(callable $cf3j_filtro): array
    {
        $cf3j_sumas = [];
        $cf3j_lineas = $cf3j_filtro($this->lineasVigentes($this->periodo))->select(['detalle_comprobantes.cuenta_id', 'debe', 'haber'])->cursor();

        foreach ($cf3j_lineas as $cf3j_linea) {
            $cf3j_sumas[$cf3j_linea->cuenta_id] = ($cf3j_sumas[$cf3j_linea->cuenta_id] ?? 0)
                + Montos::aCentavos($cf3j_linea->debe) - Montos::aCentavos($cf3j_linea->haber);
        }

        return $cf3j_sumas;
    }

    // ¿Hay comprobantes vigentes en bolivianos de gestiones anteriores?
    private function hayGestionesAnteriores(): bool
    {
        return Comprobante::query()
            ->where('gestion', '<', $this->periodo->gestion)
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->where('moneda', self::MONEDA)
            ->exists();
    }

    // Código de la clase (nivel 1) de una cuenta, siguiendo a sus padres
    private function raiz(int $cf3j_id): string
    {
        $cf3j_cuenta = $this->cuentas()[$cf3j_id];

        while ($cf3j_cuenta->cuenta_padre_id !== null) {
            $cf3j_cuenta = $this->cuentas()[$cf3j_cuenta->cuenta_padre_id];
        }

        return $cf3j_cuenta->codigo_cuenta;
    }

    // Todo el plan por id, también las cuentas desactivadas: pueden tener saldo
    private function cuentas(): Collection
    {
        return $this->cuentas ??= Cuenta::query()->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'cuenta_padre_id', 'flujo_efectivo'])->keyBy('id');
    }
}
