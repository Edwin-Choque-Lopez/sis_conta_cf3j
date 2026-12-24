<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Reportes\Concerns\LeeAsientos;
use App\Support\Montos;
use Illuminate\Support\Collection;

// Balance de comprobación de sumas y saldos con el formato del SIAT: solo cuentas analíticas con movimiento, antes de los asientos de cierre
class SumasYSaldos
{
    use LeeAsientos;

    // Columnas de importes de cada cuenta y de los totales, en centavos
    public const IMPORTES = ['debe', 'haber', 'deudor', 'acreedor'];

    // Cuentas del balance, una vez calculadas
    private ?Collection $cuentas = null;

    public function __construct(public readonly Periodo $periodo) {}

    // Cuentas con movimiento por código, con sus sumas y su saldo en una sola columna
    public function cuentas(): Collection
    {
        return $this->cuentas ??= $this->calcularCuentas();
    }

    // Suma de cada columna de importes
    public function totales(): array
    {
        return collect(self::IMPORTES)->mapWithKeys(fn (string $cf3j_columna) => [$cf3j_columna => $this->cuentas()->sum($cf3j_columna)])->all();
    }

    // Importe para mostrar: el cero es un guion
    public static function mostrar(int $cf3j_centavos): string
    {
        return $cf3j_centavos === 0 ? '-' : Montos::mostrar($cf3j_centavos);
    }

    // Lo que se debe revisar antes de presentar el balance
    public function avisos(): array
    {
        $cf3j_dolares = $this->avisoDolares(Comprobante::query()
            ->where('gestion', $this->periodo->gestion)
            ->where('clase_asiento', '!=', 'CIERRE')
            ->whereDate('fecha', '<=', $this->periodo->hasta));
        $cf3j_incompletas = $this->cuentas()->where('analitica', '')->pluck('codigo');

        return array_values(array_filter([
            $cf3j_dolares,
            $cf3j_incompletas->isEmpty() ? null : 'El SIAT pide cuentas analíticas de 10 dígitos y estas no lo son: '.$cf3j_incompletas->implode(', ').'.',
        ]));
    }

    private function calcularCuentas(): Collection
    {
        $cf3j_sumas = [];

        // Se suma en PHP con centavos enteros y el cast del modelo (texto exacto)
        $cf3j_lineas = $this->lineasVigentes($this->periodo)
            ->where('comprobantes.clase_asiento', '!=', 'CIERRE')
            ->select(['detalle_comprobantes.cuenta_id', 'debe', 'haber'])
            ->cursor();

        foreach ($cf3j_lineas as $cf3j_linea) {
            $cf3j_sumas[$cf3j_linea->cuenta_id] ??= ['debe' => 0, 'haber' => 0];
            $cf3j_sumas[$cf3j_linea->cuenta_id]['debe'] += Montos::aCentavos($cf3j_linea->debe);
            $cf3j_sumas[$cf3j_linea->cuenta_id]['haber'] += Montos::aCentavos($cf3j_linea->haber);
        }

        // Nombre de las cuentas principales (nivel 4) por código
        $cf3j_principales = Cuenta::query()->where('nivel', 4)->pluck('nombre_cuenta', 'codigo_cuenta');

        return Cuenta::query()->whereIn('id', array_keys($cf3j_sumas))->orderBy('codigo_cuenta')->get()
            ->map(function (Cuenta $cf3j_cuenta) use ($cf3j_sumas, $cf3j_principales) {
                ['debe' => $cf3j_debe, 'haber' => $cf3j_haber] = $cf3j_sumas[$cf3j_cuenta->id];
                $cf3j_partes = $cf3j_cuenta->codigoSiat();
                $cf3j_principal = $cf3j_principales->get(substr($cf3j_cuenta->codigo_cuenta, 0, 7));

                return [
                    'id' => $cf3j_cuenta->id,
                    'codigo' => $cf3j_cuenta->codigo_cuenta,
                    ...$cf3j_partes,
                    'nombre' => $cf3j_cuenta->nombre_cuenta,
                    'cuenta_principal' => $cf3j_principal === null ? ''
                        : "{$cf3j_principal} [{$cf3j_partes['clase']}.{$cf3j_partes['grupo']}.{$cf3j_partes['subgrupo']}.{$cf3j_partes['principal']}]",
                    'debe' => $cf3j_debe,
                    'haber' => $cf3j_haber,
                    'deudor' => max($cf3j_debe - $cf3j_haber, 0),
                    'acreedor' => max($cf3j_haber - $cf3j_debe, 0),
                ];
            });
    }
}
