<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\Cuenta;
use App\Models\DetalleComprobante;
use App\Reportes\Concerns\LeeAsientos;
use App\Support\Montos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

// Libro Mayor: los movimientos de cada cuenta en un período, con su saldo anterior y su saldo acumulado
class LibroMayor
{
    use LeeAsientos;

    // Cuentas de nivel 1 cuyo saldo crece con el debe (1 activo y 5 egresos); en las demás crece con el haber
    private const RAICES_DEUDORAS = ['1', '5'];

    // Abreviatura del documento de respaldo cuando no es un cheque
    private const PREFIJOS_DOCUMENTO = ['RECIBO' => 'Rec. ', 'BANCO' => 'Bco. '];

    // Cuentas elegidas (null: todas)
    private readonly ?array $idsCuentas;

    // Cuentas del reporte con sus totales, una vez calculadas
    private ?Collection $cuentas = null;

    public function __construct(
        public readonly Periodo $periodo,
        public readonly ?Cuenta $cuenta = null, // null: todas; si agrupa a otras, todas sus subcuentas
    ) {
        $this->idsCuentas = $cuenta ? $this->conSubcuentas($cuenta->id) : null;
    }

    // ¿Se eligió una sola cuenta de movimiento?
    public function esDeUnaCuenta(): bool
    {
        return $this->idsCuentas !== null && count($this->idsCuentas) === 1;
    }

    // Cuentas con saldo o movimientos y sus totales en centavos, por código; la elegida sale aunque no tenga ninguno
    public function cuentas(): Collection
    {
        return $this->cuentas ??= $this->calcularCuentas();
    }

    private function calcularCuentas(): Collection
    {
        $cf3j_desde = $this->periodo->desde->toDateString();
        $cf3j_sumas = [];

        // Se suma en PHP con centavos enteros y el cast del modelo (texto exacto)
        $cf3j_lineas = $this->lineas()->select(['detalle_comprobantes.cuenta_id', 'debe', 'haber', 'comprobantes.fecha as fecha'])->cursor();

        foreach ($cf3j_lineas as $cf3j_linea) {
            $cf3j_suma = &$cf3j_sumas[$cf3j_linea->cuenta_id];
            $cf3j_suma ??= ['debe_anterior' => 0, 'haber_anterior' => 0, 'debe' => 0, 'haber' => 0, 'movimientos' => 0];
            $cf3j_antes = substr((string) $cf3j_linea->fecha, 0, 10) < $cf3j_desde ? '_anterior' : '';

            $cf3j_suma["debe{$cf3j_antes}"] += Montos::aCentavos($cf3j_linea->debe);
            $cf3j_suma["haber{$cf3j_antes}"] += Montos::aCentavos($cf3j_linea->haber);
            $cf3j_suma['movimientos'] += $cf3j_antes ? 0 : 1;
            unset($cf3j_suma);
        }

        $cf3j_ids = $this->esDeUnaCuenta() ? $this->idsCuentas : array_keys($cf3j_sumas);

        return Cuenta::query()->whereIn('id', $cf3j_ids)->orderBy('codigo_cuenta')->get()
            ->map(function (Cuenta $cf3j_cuenta) use ($cf3j_sumas) {
                $cf3j_suma = $cf3j_sumas[$cf3j_cuenta->id] ?? ['debe_anterior' => 0, 'haber_anterior' => 0, 'debe' => 0, 'haber' => 0, 'movimientos' => 0];
                $cf3j_deudora = in_array($cf3j_cuenta->codigo_cuenta[0], self::RAICES_DEUDORAS, true);
                $cf3j_anterior = $this->saldo($cf3j_deudora, $cf3j_suma['debe_anterior'], $cf3j_suma['haber_anterior']);

                return [
                    'id' => $cf3j_cuenta->id,
                    'codigo' => $cf3j_cuenta->codigo_cuenta,
                    'nombre' => $cf3j_cuenta->nombre_cuenta,
                    'deudora' => $cf3j_deudora,
                    'anterior' => $cf3j_anterior,
                    'debe' => $cf3j_suma['debe'],
                    'haber' => $cf3j_suma['haber'],
                    'saldo' => $cf3j_anterior + $this->saldo($cf3j_deudora, $cf3j_suma['debe'], $cf3j_suma['haber']),
                    'movimientos' => $cf3j_suma['movimientos'],
                ];
            })
            // Una cuenta en cero y sin movimientos en el período no aporta nada al libro
            ->filter(fn (array $cf3j_cuenta) => $this->esDeUnaCuenta() || $cf3j_cuenta['movimientos'] > 0 || $cf3j_cuenta['anterior'] !== 0)
            ->values();
    }

    // Líneas de la cuenta en el período, en orden
    public function consulta(int $cf3j_cuentaId): Builder
    {
        return $this->ordenar($this->lineas())
            ->whereDate('comprobantes.fecha', '>=', $this->periodo->desde)
            ->where('detalle_comprobantes.cuenta_id', $cf3j_cuentaId)
            ->orderBy('detalle_comprobantes.orden')
            ->select('detalle_comprobantes.*')
            ->with(['comprobante.entidad', 'comprobante.personal']);
    }

    // Todos los movimientos de una cuenta de cuentas(), con su saldo acumulado
    public function movimientos(array $cf3j_cuenta): LazyCollection
    {
        return $this->conSaldo($this->consulta($cf3j_cuenta['id'])->lazy(500), $cf3j_cuenta['deudora'], $cf3j_cuenta['anterior']);
    }

    // Agrega a cada línea el saldo acumulado a partir de un saldo inicial
    public function conSaldo(iterable $cf3j_lineas, bool $cf3j_deudora, int $cf3j_saldo): LazyCollection
    {
        return LazyCollection::make(function () use ($cf3j_lineas, $cf3j_deudora, $cf3j_saldo) {
            foreach ($cf3j_lineas as $cf3j_linea) {
                $cf3j_debe = Montos::aCentavos($cf3j_linea->debe);
                $cf3j_haber = Montos::aCentavos($cf3j_linea->haber);
                $cf3j_saldo += $this->saldo($cf3j_deudora, $cf3j_debe, $cf3j_haber);

                yield $this->movimiento($cf3j_linea, $cf3j_debe, $cf3j_haber, $cf3j_saldo);
            }
        });
    }

    // Saldo según la naturaleza de la cuenta: positivo cuando es el que le corresponde
    public function saldo(bool $cf3j_deudora, int $cf3j_debe, int $cf3j_haber): int
    {
        return $cf3j_deudora ? $cf3j_debe - $cf3j_haber : $cf3j_haber - $cf3j_debe;
    }

    // Día del saldo anterior: el previo al período
    public function fechaAnterior(): Carbon
    {
        return $this->periodo->desde->copy()->subDay();
    }

    // Filas que ocupa el reporte impreso: encabezado, saldo anterior y total de cada cuenta, más sus movimientos
    public function cantidadFilas(): int
    {
        return $this->cuentas()->count() * 5 + $this->cuentas()->sum('movimientos');
    }

    // Aviso con los comprobantes en dólares de estas cuentas (también los que faltan en el saldo anterior); null si no hay
    public function avisoExcluidos(): ?string
    {
        return $this->avisoDolares(Comprobante::query()
            ->where('gestion', $this->periodo->gestion)
            ->whereDate('fecha', '<=', $this->periodo->hasta)
            ->when($this->idsCuentas, fn (Builder $cf3j_consulta) => $cf3j_consulta->whereHas('detalles', fn ($cf3j_detalle) => $cf3j_detalle->whereIn('cuenta_id', $this->idsCuentas))));
    }

    // Líneas vigentes en bolivianos desde el inicio de la gestión hasta el final del período (el saldo sale del asiento de apertura)
    private function lineas(): Builder
    {
        return DetalleComprobante::query()
            ->join('comprobantes', 'comprobantes.id', '=', 'detalle_comprobantes.comprobante_id')
            ->where('comprobantes.gestion', $this->periodo->gestion)
            ->where('comprobantes.moneda', self::MONEDA)
            ->where('comprobantes.estado', Comprobante::ESTADO_VIGENTE)
            ->whereDate('comprobantes.fecha', '<=', $this->periodo->hasta)
            ->when($this->idsCuentas, fn (Builder $cf3j_consulta) => $cf3j_consulta->whereIn('detalle_comprobantes.cuenta_id', $this->idsCuentas));
    }

    // Datos de un movimiento; los montos van en centavos enteros
    private function movimiento(DetalleComprobante $cf3j_linea, int $cf3j_debe, int $cf3j_haber, int $cf3j_saldo): array
    {
        $cf3j_comprobante = $cf3j_linea->comprobante;

        return [
            'id' => $cf3j_linea->id,
            'comprobante_id' => $cf3j_comprobante->id,
            'fecha' => $cf3j_comprobante->fecha,
            'numero' => $cf3j_comprobante->numeroFormateado(),
            'razon_social' => $cf3j_comprobante->destinatario()['nombre'],
            'glosa' => $cf3j_comprobante->glosa_general,
            'referencia' => $cf3j_linea->glosa_linea,
            // La columna es del cheque: un recibo o un número de banco se distingue con su abreviatura
            'documento' => $cf3j_comprobante->numero_documento === null ? ''
                : (self::PREFIJOS_DOCUMENTO[$cf3j_comprobante->tipo_documento] ?? '').$cf3j_comprobante->numero_documento,
            'tipo_cambio' => Cotizacion::sinCeros($cf3j_comprobante->tipo_cambio),
            'debe' => $cf3j_debe,
            'haber' => $cf3j_haber,
            'saldo' => $cf3j_saldo,
        ];
    }

    // Id de la cuenta y de todas las que cuelgan de ella que reciben movimientos (las agrupadoras no los tienen)
    private function conSubcuentas(int $cf3j_cuentaId): array
    {
        $cf3j_hijas = Cuenta::query()->whereNotNull('cuenta_padre_id')->get(['id', 'cuenta_padre_id'])->groupBy('cuenta_padre_id');
        $cf3j_pendientes = [$cf3j_cuentaId];
        $cf3j_hojas = [];

        while ($cf3j_pendientes) {
            $cf3j_id = array_pop($cf3j_pendientes);
            $cf3j_suyas = $cf3j_hijas->get($cf3j_id)?->pluck('id')->all() ?? [];
            $cf3j_suyas ? array_push($cf3j_pendientes, ...$cf3j_suyas) : $cf3j_hojas[] = $cf3j_id;
        }

        return $cf3j_hojas;
    }
}
