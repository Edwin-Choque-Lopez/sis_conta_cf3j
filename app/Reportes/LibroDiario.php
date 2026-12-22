<?php

namespace App\Reportes;

use App\Models\Comprobante;
use App\Models\Cotizacion;
use App\Models\DetalleComprobante;
use App\Support\Montos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\LazyCollection;

// Libro Diario: los asientos de un período en orden de fecha, con sus cuentas, debe y haber (lo usan la pantalla, el Excel y el PDF)
class LibroDiario
{
    // Moneda del reporte: los comprobantes en otra moneda no se suman hasta definir su conversión
    public const MONEDA = 'BOB';

    // Orden dentro de la misma fecha: la apertura primero y el cierre al final
    private const ORDEN_CLASE = "case clase_asiento when 'APERTURA' then 0 when 'CIERRE' then 2 else 1 end";

    // Después, por tipo como en el Nro. Doc.: 1 ingreso, 2 egreso, 3 traspaso
    private const ORDEN_TIPO = "case tipo_comprobante when 'INGRESO' then 1 when 'EGRESO' then 2 else 3 end";

    public function __construct(
        public readonly Periodo $periodo,
        public readonly ?string $tipo = null, // null: los tres tipos
        public readonly bool $conAnulados = false,
    ) {}

    // Comprobantes en bolivianos del período, ordenados y con lo necesario para mostrarlos
    public function consulta(): Builder
    {
        return $this->filtrados()
            ->where('moneda', self::MONEDA)
            ->when(! $this->conAnulados, fn (Builder $cf3j_consulta) => $cf3j_consulta->where('estado', Comprobante::ESTADO_VIGENTE))
            ->with(['entidad', 'personal', 'detalles.cuenta:id,codigo_cuenta,nombre_cuenta'])
            ->orderBy('fecha')
            ->orderByRaw(self::ORDEN_CLASE)
            ->orderByRaw(self::ORDEN_TIPO)
            ->orderBy('numero_correlativo')
            ->orderBy('id');
    }

    // Todos los asientos del período, leídos por partes para no cargar el año entero en memoria
    public function asientos(): LazyCollection
    {
        return $this->consulta()->lazy(200)->map($this->asiento(...));
    }

    // Datos de un asiento; los montos van en centavos enteros
    public function asiento(Comprobante $cf3j_comprobante): array
    {
        $cf3j_lineas = $cf3j_comprobante->detalles->map(fn (DetalleComprobante $cf3j_detalle) => [
            'codigo' => $cf3j_detalle->cuenta->codigo_cuenta,
            'cuenta' => $cf3j_detalle->cuenta->nombre_cuenta,
            'glosa' => $cf3j_detalle->glosa_linea,
            'debe' => Montos::aCentavos($cf3j_detalle->debe),
            'haber' => Montos::aCentavos($cf3j_detalle->haber),
        ]);

        return [
            'id' => $cf3j_comprobante->id,
            'fecha' => $cf3j_comprobante->fecha,
            'numero' => $cf3j_comprobante->numeroFormateado(),
            'tipo_comprobante' => $cf3j_comprobante->tipo_comprobante,
            // Solo las clases que no son normales llevan etiqueta
            'clase' => $cf3j_comprobante->clase_asiento === Comprobante::CLASE_NORMAL ? null : Comprobante::CLASES_ASIENTO[$cf3j_comprobante->clase_asiento],
            'destinatario' => $cf3j_comprobante->destinatario()['nombre'],
            'glosa' => $cf3j_comprobante->glosa_general,
            'tipo_cambio' => Cotizacion::sinCeros($cf3j_comprobante->tipo_cambio),
            // N° de cheque, de recibo o de banco, según el comprobante
            'etiqueta_documento' => Comprobante::etiquetaDocumento($cf3j_comprobante->tipo_documento),
            'numero_documento' => $cf3j_comprobante->numero_documento,
            'anulado' => $cf3j_comprobante->esAnulado(),
            'lineas' => $cf3j_lineas->all(),
            'debe' => $cf3j_lineas->sum('debe'),
            'haber' => $cf3j_lineas->sum('haber'),
        ];
    }

    // Totales del período completo en centavos; los anulados se cuentan aparte y nunca se suman
    public function totales(): array
    {
        $cf3j_vigentes = $this->filtrados()->where('moneda', self::MONEDA)->where('estado', Comprobante::ESTADO_VIGENTE);
        $cf3j_debe = 0;
        $cf3j_haber = 0;

        // Se suma en PHP con centavos enteros y el cast del modelo (texto exacto): SUM() puede devolver decimales inexactos
        $cf3j_montos = DetalleComprobante::query()
            ->whereIn('comprobante_id', $cf3j_vigentes->clone()->select('id'))
            ->select(['debe', 'haber'])
            ->cursor();

        foreach ($cf3j_montos as $cf3j_monto) {
            $cf3j_debe += Montos::aCentavos($cf3j_monto->debe);
            $cf3j_haber += Montos::aCentavos($cf3j_monto->haber);
        }

        return [
            'asientos' => $cf3j_vigentes->count(),
            'anulados' => $this->conAnulados
                ? $this->filtrados()->where('moneda', self::MONEDA)->where('estado', Comprobante::ESTADO_ANULADO)->count()
                : 0,
            'debe' => $cf3j_debe,
            'haber' => $cf3j_haber,
        ];
    }

    // Filas que ocupa el reporte impreso: cabecera (4), títulos y total de cada asiento, más sus líneas
    public function cantidadFilas(): int
    {
        $cf3j_ids = $this->consulta()->reorder()->select('id');

        return $cf3j_ids->count() * 6 + DetalleComprobante::query()->whereIn('comprobante_id', $cf3j_ids)->count();
    }

    // Aviso con los comprobantes vigentes en dólares que el reporte no incluye; null si no hay
    public function avisoExcluidos(): ?string
    {
        $cf3j_excluidos = $this->filtrados()
            ->where('moneda', '!=', self::MONEDA)
            ->where('estado', Comprobante::ESTADO_VIGENTE)
            ->orderBy('fecha')->orderBy('id')
            ->get(['id', 'tipo_comprobante', 'mes', 'numero_correlativo']);

        if ($cf3j_excluidos->isEmpty()) {
            return null;
        }

        // Se nombran hasta cinco; del resto, solo cuántos son
        $cf3j_lista = $cf3j_excluidos->take(5)->map(fn (Comprobante $cf3j_comprobante) => $cf3j_comprobante->numeroFormateado())->implode(', ');
        $cf3j_resto = $cf3j_excluidos->count() - 5;

        return ($cf3j_excluidos->count() === 1 ? 'No incluye 1 comprobante en dólares: ' : "No incluye {$cf3j_excluidos->count()} comprobantes en dólares: ")
            .$cf3j_lista.($cf3j_resto > 0 ? " y {$cf3j_resto} más" : '').'.';
    }

    // Filtros en palabras para el encabezado: "Del 01/07/2026 al 31/07/2026 · Solo ingresos"
    public function descripcion(): string
    {
        return $this->periodo->texto()
            .($this->tipo ? ' · Solo '.mb_strtolower($this->tipo).'s' : '')
            .($this->conAnulados ? ' · Con anulados' : '');
    }

    // Comprobantes del período y del tipo elegido, de cualquier moneda y estado
    private function filtrados(): Builder
    {
        return Comprobante::query()
            ->where('gestion', $this->periodo->gestion)
            ->whereDate('fecha', '>=', $this->periodo->desde)
            ->whereDate('fecha', '<=', $this->periodo->hasta)
            ->when($this->tipo, fn (Builder $cf3j_consulta) => $cf3j_consulta->where('tipo_comprobante', $this->tipo));
    }
}
