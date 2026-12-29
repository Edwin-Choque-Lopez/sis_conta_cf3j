<?php

namespace App\Reportes;

// Estado de evolución del patrimonio: una columna por cuenta de patrimonio de nivel 4, con su saldo al inicio, su movimiento y su saldo final
class EvolucionPatrimonio
{
    private const PATRIMONIO = ['3'];

    // Las columnas son las cuentas de nivel 4, como en iContab
    private const NIVEL_COLUMNAS = 4;

    // Nombres de la primera y la última fila
    public const INICIO = 'SALDOS AL INICIO';

    public const FINAL = 'SALDOS AL FINAL DEL PERIODO';

    // Base de los saldos de las cuentas
    public readonly SaldosCuentas $saldos;

    // Columnas y filas, una vez calculadas
    private ?array $columnas = null;

    private ?array $filas = null;

    // Los saldos se pueden compartir entre estados del mismo período
    public function __construct(public readonly Periodo $periodo, ?SaldosCuentas $cf3j_saldos = null)
    {
        $this->saldos = $cf3j_saldos ?? new SaldosCuentas($periodo);
    }

    // Cuentas de patrimonio con saldo o movimiento, en orden de código: [id, codigo, nombre]
    public function columnas(): array
    {
        $this->calcular();

        return $this->columnas;
    }

    // Filas en orden: saldos al inicio, el movimiento de cada cuenta y saldos al final; importes en centavos por id de columna
    public function filas(): array
    {
        $this->calcular();

        return $this->filas;
    }

    // Patrimonio total al corte: el mismo del balance general
    public function total(): int
    {
        return $this->filas()[array_key_last($this->filas())]['total'];
    }

    // Lo que se debe revisar antes de presentarlo
    public function avisos(): array
    {
        return $this->saldos->avisos();
    }

    private function calcular(): void
    {
        if ($this->filas !== null) {
            return;
        }

        $cf3j_iniciales = $this->saldos->agrupados($this->saldos->iniciales(), self::PATRIMONIO, self::NIVEL_COLUMNAS);
        $cf3j_finales = $this->saldos->agrupados($this->saldos->finales(), self::PATRIMONIO, self::NIVEL_COLUMNAS);

        // Una cuenta que empezó y terminó en cero no se muestra
        $this->columnas = collect($cf3j_iniciales + $cf3j_finales)->keys()
            ->filter(fn (int $cf3j_id) => ($cf3j_iniciales[$cf3j_id] ?? 0) !== 0 || ($cf3j_finales[$cf3j_id] ?? 0) !== 0)
            ->map(fn (int $cf3j_id) => $this->saldos->cuenta($cf3j_id))
            ->sortBy('codigo_cuenta', SORT_STRING)
            ->map(fn ($cf3j_cuenta) => ['id' => $cf3j_cuenta->id, 'codigo' => $cf3j_cuenta->codigo_cuenta, 'nombre' => $cf3j_cuenta->nombre_cuenta])
            ->values()->all();

        $this->filas = [$this->fila('inicio', self::INICIO, $cf3j_iniciales)];
        foreach ($this->columnas as ['id' => $cf3j_id, 'nombre' => $cf3j_nombre]) {
            // El movimiento incluye el resultado de la gestión en su cuenta
            $cf3j_movimiento = ($cf3j_finales[$cf3j_id] ?? 0) - ($cf3j_iniciales[$cf3j_id] ?? 0);
            if ($cf3j_movimiento !== 0) {
                $this->filas[] = $this->fila('movimiento', $cf3j_nombre, [$cf3j_id => $cf3j_movimiento]);
            }
        }
        $this->filas[] = $this->fila('final', self::FINAL, $cf3j_finales);
    }

    // Fila con un importe por columna (cero si no tiene) y su total
    private function fila(string $cf3j_tipo, string $cf3j_nombre, array $cf3j_importes): array
    {
        $cf3j_completos = [];
        foreach ($this->columnas as ['id' => $cf3j_id]) {
            $cf3j_completos[$cf3j_id] = $cf3j_importes[$cf3j_id] ?? 0;
        }

        return ['tipo' => $cf3j_tipo, 'nombre' => $cf3j_nombre, 'importes' => $cf3j_completos, 'total' => array_sum($cf3j_completos)];
    }
}
