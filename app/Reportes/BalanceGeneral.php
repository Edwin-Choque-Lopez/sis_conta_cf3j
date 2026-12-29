<?php

namespace App\Reportes;

// Balance general a una fecha de corte: activo, pasivo y patrimonio con la estructura de iContab; el resultado de la gestión va en su cuenta
class BalanceGeneral
{
    // Clases que muestra
    private const RAICES = ['1', '2', '3'];

    // Las notas van en las cuentas de nivel 4 y empiezan en la 5, como en iContab
    private const NIVEL_NOTAS = 4;

    private const PRIMERA_NOTA = 5;

    // Base de los saldos de las cuentas
    public readonly SaldosCuentas $saldos;

    // Filas del balance, una vez calculadas
    private ?array $filas = null;

    // Los saldos se pueden compartir entre estados del mismo período
    public function __construct(public readonly Periodo $periodo, ?SaldosCuentas $cf3j_saldos = null)
    {
        $this->saldos = $cf3j_saldos ?? new SaldosCuentas($periodo);
    }

    // Cuentas con saldo en orden de código, con su nivel (1 a 5), su nota y su importe en centavos
    public function filas(): array
    {
        return $this->filas ??= $this->calcularFilas();
    }

    // Totales del pie
    public function totales(): array
    {
        return [
            'activo' => $this->totalClase('1'),
            'pasivo_patrimonio' => $this->totalClase('2') + $this->totalClase('3'),
        ];
    }

    // ¿El activo es igual al pasivo más el patrimonio?
    public function cuadra(): bool
    {
        return $this->totales()['activo'] === $this->totales()['pasivo_patrimonio'];
    }

    // Lo que se debe revisar antes de presentarlo
    public function avisos(): array
    {
        return $this->saldos->avisos();
    }

    private function calcularFilas(): array
    {
        $cf3j_nota = self::PRIMERA_NOTA;

        return array_map(function (array $cf3j_fila) use (&$cf3j_nota) {
            return [...$cf3j_fila, 'nota' => $cf3j_fila['nivel'] === self::NIVEL_NOTAS ? 'NOTA '.$cf3j_nota++ : ''];
        }, $this->saldos->arbol($this->saldos->finales(), self::RAICES));
    }

    // Importe de una clase; cero si no tiene cuentas con saldo
    private function totalClase(string $cf3j_codigo): int
    {
        return array_column($this->filas(), 'importe', 'codigo')[$cf3j_codigo] ?? 0;
    }
}
