<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Cuenta;
use App\Reportes\Concerns\LeeAsientos;
use App\Support\Montos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

// Estado de resultados: ingresos (clase 4) menos egresos (clase 5) del período, por rubros y sin los asientos de cierre
class EstadoResultados
{
    use LeeAsientos;

    // Niveles de cuenta que se pueden elegir => etiqueta
    public const NIVELES = [
        4 => 'Resumido (nivel 4)',
        5 => 'Por cuenta (nivel 5)',
        6 => 'Detallado (nivel 6)',
    ];

    public const NIVEL_PREDETERMINADO = 5;

    // Rubros en el orden del estado: código con el que empiezan sus cuentas (vale el más largo), si suman y su título
    private const RUBROS = [
        'ingresos' => ['401', true, 'INGRESOS OPERATIVOS'],
        'devoluciones' => ['50103', false, '(-) DEVOLUCIONES, DESCUENTOS Y REBAJAS CONCEDIDAS'],
        'costos' => ['501', false, '(-) COSTOS OPERATIVOS'],
        'administracion' => ['502', false, '(-) GASTOS DE ADMINISTRACIÓN'],
        'comercializacion' => ['503', false, '(-) GASTOS DE COMERCIALIZACIÓN'],
        'otros_ingresos' => ['4', true, '(+) OTROS INGRESOS'],
        'financieros' => ['504', false, '(-) GASTOS FINANCIEROS'],
        'ajustes_ingreso' => ['404', true, '(+) AJUSTES Y DIFERENCIAS DE CAMBIO (INGRESOS)'],
        'ajustes_egreso' => ['506', false, '(-) AJUSTES Y DIFERENCIAS DE CAMBIO (EGRESOS)'],
        'otros_egresos' => ['5', false, '(-) OTROS EGRESOS'],
        'iue' => ['5020503', false, '(-) IMPUESTO SOBRE LAS UTILIDADES DE LAS EMPRESAS (IUE)'],
    ];

    // Resultados: rubro después del que van => [clave, título si es ganancia, título si es pérdida]
    private const RESULTADOS = [
        'devoluciones' => ['ingresos_netos', 'INGRESOS NETOS', 'INGRESOS NETOS'],
        'costos' => ['bruta', 'UTILIDAD BRUTA', 'PÉRDIDA BRUTA'],
        'comercializacion' => ['operativa', 'UTILIDAD OPERATIVA', 'PÉRDIDA OPERATIVA'],
        'otros_egresos' => ['antes_impuestos', 'UTILIDAD ANTES DE IMPUESTOS', 'PÉRDIDA ANTES DE IMPUESTOS'],
        'iue' => ['neta', 'UTILIDAD NETA DEL PERÍODO', 'PÉRDIDA NETA DEL PERÍODO'],
    ];

    // Cuenta del patrimonio que recibe el resultado al cerrar
    private const RESULTADO_DEL_EJERCICIO = '30104';

    // Filas del estado, una vez calculadas
    private ?array $filas = null;

    public function __construct(
        public readonly Periodo $periodo,
        public readonly int $nivel = self::NIVEL_PREDETERMINADO,
    ) {}

    // Filas en orden: rubro (con su total), sus cuentas (parcial) y los resultados; importes en centavos
    public function filas(): array
    {
        return $this->filas ??= $this->calcularFilas();
    }

    // Resultado final del período: positivo es utilidad y negativo es pérdida
    public function resultado(): int
    {
        return $this->filas()[array_key_last($this->filas())]['total'];
    }

    // El período tiene al menos una cuenta de ingresos o egresos con movimiento
    public function tieneMovimientos(): bool
    {
        return in_array('cuenta', array_column($this->filas(), 'tipo'), true);
    }

    // Importe para mostrar: el cero es un guion y los negativos van entre paréntesis
    public static function mostrar(?int $cf3j_centavos): string
    {
        return match (true) {
            $cf3j_centavos === null => '',
            $cf3j_centavos === 0 => '-',
            $cf3j_centavos < 0 => '('.Montos::mostrar(-$cf3j_centavos).')',
            default => Montos::mostrar($cf3j_centavos),
        };
    }

    // Lo que se debe revisar antes de presentar el estado
    public function avisos(): array
    {
        return array_values(array_filter([
            $this->avisoDolares($this->comprobantesDelPeriodo()->whereHas('detalles.cuenta', $this->deResultados(...))),
            $this->avisoCierreSinClase(),
        ]));
    }

    // Asientos que pasan ingresos o egresos al resultado del ejercicio sin la clase CIERRE: dejarían el estado en cero
    private function avisoCierreSinClase(): ?string
    {
        $cf3j_asientos = $this->comprobantesDelPeriodo()
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->where('moneda', self::MONEDA)
            ->whereHas('detalles.cuenta', $this->deResultados(...))
            ->whereHas('detalles.cuenta', fn (Builder $cf3j_cuenta) => $cf3j_cuenta->where('codigo_cuenta', 'like', self::RESULTADO_DEL_EJERCICIO.'%'))
            ->orderBy('fecha')->orderBy('id')
            ->get(['id', 'tipo_comprobante', 'mes', 'numero_correlativo']);

        return $cf3j_asientos->isEmpty() ? null
            : 'Parecen asientos de cierre, pero no tienen la clase «Cierre» y cambian este resultado: '
                .$cf3j_asientos->map(fn (Comprobante $cf3j_comprobante) => $cf3j_comprobante->numeroFormateado())->implode(', ').'.';
    }

    // Comprobantes del período que no son de cierre (de cualquier estado y moneda)
    private function comprobantesDelPeriodo(): Builder
    {
        return Comprobante::query()
            ->where('gestion', $this->periodo->gestion)
            ->where('clase_asiento', '!=', 'CIERRE')
            ->whereDate('fecha', '>=', $this->periodo->desde)
            ->whereDate('fecha', '<=', $this->periodo->hasta);
    }

    // Solo cuentas de ingresos y egresos
    private function deResultados(Builder $cf3j_cuentas): Builder
    {
        return $cf3j_cuentas->where(fn (Builder $cf3j_clase) => $cf3j_clase->where('codigo_cuenta', 'like', '4%')->orWhere('codigo_cuenta', 'like', '5%'));
    }

    private function calcularFilas(): array
    {
        $cf3j_porRubro = $this->cuentasPorRubro();
        $cf3j_acumulado = 0;
        $cf3j_filas = [];

        foreach (self::RUBROS as $cf3j_rubro => [, $cf3j_suma, $cf3j_titulo]) {
            $cf3j_cuentas = $cf3j_porRubro[$cf3j_rubro] ?? [];

            // Un rubro sin movimientos no se muestra
            if ($cf3j_cuentas) {
                $cf3j_total = array_sum(array_column($cf3j_cuentas, 'parcial'));
                $cf3j_acumulado += $cf3j_suma ? $cf3j_total : -$cf3j_total;
                $cf3j_filas[] = $this->fila('rubro', $cf3j_rubro, $cf3j_titulo, $cf3j_total);
                array_push($cf3j_filas, ...$cf3j_cuentas);
            }

            if ($cf3j_resultado = self::RESULTADOS[$cf3j_rubro] ?? null) {
                [$cf3j_clave, $cf3j_ganancia, $cf3j_perdida] = $cf3j_resultado;
                $cf3j_filas[] = $this->fila('resultado', $cf3j_clave, $cf3j_acumulado < 0 ? $cf3j_perdida : $cf3j_ganancia, $cf3j_acumulado);
            }
        }

        return $cf3j_filas;
    }

    // Fila de un rubro o de un resultado
    private function fila(string $cf3j_tipo, string $cf3j_clave, string $cf3j_nombre, int $cf3j_total): array
    {
        return ['tipo' => $cf3j_tipo, 'clave' => $cf3j_clave, 'id' => null, 'codigo' => '', 'nombre' => $cf3j_nombre, 'parcial' => null, 'total' => $cf3j_total];
    }

    // Cuentas con movimiento agrupadas al nivel elegido, dentro de su rubro y por código
    private function cuentasPorRubro(): array
    {
        $cf3j_cuentas = $this->deResultados(Cuenta::query())->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'cuenta_padre_id'])->keyBy('id');
        $cf3j_porRubro = [];

        foreach ($this->sumas() as $cf3j_id => $cf3j_saldo) {
            $cf3j_rubro = $this->rubro($cf3j_cuentas[$cf3j_id]->codigo_cuenta);
            $cf3j_cuenta = $this->cuentaDelNivel($cf3j_cuentas, $cf3j_id);

            $cf3j_porRubro[$cf3j_rubro][$cf3j_cuenta->codigo_cuenta] ??= [
                'tipo' => 'cuenta', 'clave' => $cf3j_rubro, 'id' => $cf3j_cuenta->id, 'codigo' => $cf3j_cuenta->codigo_cuenta,
                'nombre' => $cf3j_cuenta->nombre_cuenta, 'parcial' => 0, 'total' => null,
            ];
            // El saldo va en el sentido del rubro: haber - debe en los ingresos y debe - haber en los egresos
            $cf3j_porRubro[$cf3j_rubro][$cf3j_cuenta->codigo_cuenta]['parcial'] += self::RUBROS[$cf3j_rubro][1] ? $cf3j_saldo : -$cf3j_saldo;
        }

        return array_map(function (array $cf3j_filas) {
            ksort($cf3j_filas, SORT_STRING);

            return array_values($cf3j_filas);
        }, $cf3j_porRubro);
    }

    // Haber menos debe de cada cuenta en el período, sumado en PHP con centavos enteros
    private function sumas(): array
    {
        $cf3j_sumas = [];
        $cf3j_lineas = $this->lineasVigentes($this->periodo)
            ->whereDate('comprobantes.fecha', '>=', $this->periodo->desde)
            ->where('comprobantes.clase_asiento', '!=', 'CIERRE')
            ->whereIn('detalle_comprobantes.cuenta_id', $this->deResultados(Cuenta::query())->select('id'))
            ->select(['detalle_comprobantes.cuenta_id', 'debe', 'haber'])
            ->cursor();

        foreach ($cf3j_lineas as $cf3j_linea) {
            $cf3j_sumas[$cf3j_linea->cuenta_id] = ($cf3j_sumas[$cf3j_linea->cuenta_id] ?? 0)
                + Montos::aCentavos($cf3j_linea->haber) - Montos::aCentavos($cf3j_linea->debe);
        }

        return $cf3j_sumas;
    }

    // Rubro de una cuenta: el del código más largo con el que empieza
    private function rubro(string $cf3j_codigo): string
    {
        $cf3j_elegido = '';
        $cf3j_largo = 0;

        foreach (self::RUBROS as $cf3j_rubro => [$cf3j_prefijo]) {
            if (strlen($cf3j_prefijo) > $cf3j_largo && str_starts_with($cf3j_codigo, $cf3j_prefijo)) {
                [$cf3j_elegido, $cf3j_largo] = [$cf3j_rubro, strlen($cf3j_prefijo)];
            }
        }

        return $cf3j_elegido;
    }

    // La cuenta o, si es más detallada que el nivel elegido, su cuenta agrupadora
    private function cuentaDelNivel(Collection $cf3j_cuentas, int $cf3j_id): Cuenta
    {
        $cf3j_cuenta = $cf3j_cuentas[$cf3j_id];

        while ($cf3j_cuenta->nivel > $this->nivel) {
            $cf3j_cuenta = $cf3j_cuentas[$cf3j_cuenta->cuenta_padre_id];
        }

        return $cf3j_cuenta;
    }
}
