<?php

namespace App\Support;

use App\Models\CobroPartida;
use App\Models\Comprobante;
use App\Models\DetalleComprobante;
use App\Models\PartidaPorCobrar;
use Illuminate\Database\Eloquent\Builder;

// Relación entre los comprobantes y las partidas por cobrar: cuánto de cada cuenta falta enlazar y qué dejó de coincidir
class EnlacesPartidas
{
    // Asientos que solo trasladan saldos: enlazarlos repetiría deudas ya registradas
    public const CLASES_EXCLUIDAS = ['APERTURA', 'CIERRE'];

    // Motivo por el que un comprobante no admite deudas ni cobros; null si los admite
    public static function motivoNoEnlazable(Comprobante $cf3j_comprobante): ?string
    {
        return match (true) {
            $cf3j_comprobante->esAnulado() => 'El comprobante está anulado.',
            $cf3j_comprobante->moneda !== Comprobante::MONEDA => 'Solo se enlazan comprobantes en bolivianos.',
            in_array($cf3j_comprobante->clase_asiento, self::CLASES_EXCLUIDAS, true) => 'Los asientos de apertura y de cierre no crean deudas ni cobros: solo trasladan saldos.',
            default => PartidaPorCobrar::motivoGestion($cf3j_comprobante->gestion),
        };
    }

    // Cada comprobante vigente con cada cuenta: total al debe y al haber, y lo ya enlazado como deuda y como cobro (en centavos)
    public static function movimientos(array $cf3j_cuentas): Builder
    {
        return DetalleComprobante::query()
            ->join('comprobantes', 'comprobantes.id', '=', 'detalle_comprobantes.comprobante_id')
            ->whereIn('detalle_comprobantes.cuenta_id', $cf3j_cuentas)
            ->where('comprobantes.estado', Comprobante::ESTADO_VIGENTE)
            ->where('comprobantes.moneda', Comprobante::MONEDA)
            ->whereNotIn('comprobantes.clase_asiento', self::CLASES_EXCLUIDAS)
            ->groupBy('detalle_comprobantes.comprobante_id', 'detalle_comprobantes.cuenta_id')
            ->select('detalle_comprobantes.comprobante_id', 'detalle_comprobantes.cuenta_id')
            ->selectRaw('sum('.PartidaPorCobrar::enCentavos('detalle_comprobantes.debe').') as total_debe')
            ->selectRaw('sum('.PartidaPorCobrar::enCentavos('detalle_comprobantes.haber').') as total_haber')
            ->selectSub(self::sumaPartidas()
                ->whereColumn('partidas_por_cobrar.comprobante_id', 'detalle_comprobantes.comprobante_id')
                ->whereColumn('partidas_por_cobrar.cuenta_id', 'detalle_comprobantes.cuenta_id'), 'registrado')
            ->selectSub(self::sumaCobros()
                ->whereColumn('cobros_partida.comprobante_id', 'detalle_comprobantes.comprobante_id')
                ->whereColumn('partidas_por_cobrar.cuenta_id', 'detalle_comprobantes.cuenta_id'), 'enlazado')
            ->withCasts(['total_debe' => 'integer', 'total_haber' => 'integer', 'registrado' => 'integer', 'enlazado' => 'integer']);
    }

    // Solo los movimientos de unas gestiones a los que les falta registrar la deuda o elegir qué se cobra
    public static function pendientes(array $cf3j_cuentas, array $cf3j_gestiones): Builder
    {
        return self::movimientos($cf3j_cuentas)
            ->whereIn('comprobantes.gestion', $cf3j_gestiones)
            ->havingRaw('(total_debe > registrado or total_haber > enlazado)');
    }

    // Lo que un comprobante todavía admite en una cuenta, en centavos: ['debe' => deudas, 'haber' => cobros]
    public static function disponible(int $cf3j_comprobanteId, int $cf3j_cuentaId): array
    {
        $cf3j_fila = self::movimientos([$cf3j_cuentaId])->where('comprobantes.id', $cf3j_comprobanteId)->first();

        return [
            'debe' => max(($cf3j_fila?->total_debe ?? 0) - ($cf3j_fila?->registrado ?? 0), 0),
            'haber' => max(($cf3j_fila?->total_haber ?? 0) - ($cf3j_fila?->enlazado ?? 0), 0),
        ];
    }

    // Comprobantes que se editaron o anularon después de enlazarlos y ya no respaldan sus deudas o cobros
    public static function avisos(array $cf3j_cuentas): array
    {
        $cf3j_lado = fn (string $cf3j_columna, string $cf3j_comprobante) => '(select coalesce(sum('.PartidaPorCobrar::enCentavos("detalle_comprobantes.{$cf3j_columna}").'), 0) from detalle_comprobantes'
            ." where detalle_comprobantes.comprobante_id = {$cf3j_comprobante} and detalle_comprobantes.cuenta_id = partidas_por_cobrar.cuenta_id)";

        $cf3j_deudas = PartidaPorCobrar::query()->whereIn('cuenta_id', $cf3j_cuentas)
            ->whereHas('comprobante', fn ($cf3j_comprobante) => $cf3j_comprobante->where('estado', Comprobante::ESTADO_VIGENTE))
            ->groupBy('comprobante_id', 'cuenta_id')->select('comprobante_id')
            ->havingRaw('sum('.PartidaPorCobrar::enCentavos('monto').') > '.$cf3j_lado('debe', 'partidas_por_cobrar.comprobante_id'))
            ->pluck('comprobante_id');

        $cf3j_cobros = CobroPartida::query()->vigentes()
            ->join('partidas_por_cobrar', 'partidas_por_cobrar.id', '=', 'cobros_partida.partida_id')
            ->whereIn('partidas_por_cobrar.cuenta_id', $cf3j_cuentas)
            ->groupBy('cobros_partida.comprobante_id', 'partidas_por_cobrar.cuenta_id')->select('cobros_partida.comprobante_id')
            ->havingRaw('sum('.PartidaPorCobrar::enCentavos('cobros_partida.monto').') > '.$cf3j_lado('haber', 'cobros_partida.comprobante_id'))
            ->pluck('comprobante_id');

        // Un cobro vigente de una deuda cuyo comprobante se anuló queda sin deuda que pagar
        $cf3j_sinDeuda = CobroPartida::query()->vigentes()
            ->whereHas('partida', fn ($cf3j_partida) => $cf3j_partida->whereIn('cuenta_id', $cf3j_cuentas)
                ->whereHas('comprobante', fn ($cf3j_comprobante) => $cf3j_comprobante->where('estado', Comprobante::ESTADO_ANULADO)))
            ->pluck('comprobante_id');

        return array_values(array_filter([
            self::nombrar($cf3j_deudas, 'Se editaron y ya no alcanzan para las deudas registradas con ellos'),
            self::nombrar($cf3j_cobros, 'Se editaron y ya no alcanzan para los cobros relacionados con ellos'),
            self::nombrar($cf3j_sinDeuda, 'Cobran deudas cuyo comprobante se anuló'),
        ]));
    }

    // Aviso con los números de hasta cinco comprobantes; null si no hay
    private static function nombrar(iterable $cf3j_ids, string $cf3j_texto): ?string
    {
        $cf3j_unicos = collect($cf3j_ids)->unique();

        if ($cf3j_unicos->isEmpty()) {
            return null;
        }

        $cf3j_numeros = Comprobante::query()->whereKey($cf3j_unicos)->orderBy('fecha')->orderBy('id')->take(5)
            ->get(['id', 'tipo_comprobante', 'mes', 'gestion', 'numero_correlativo'])
            ->map(fn (Comprobante $cf3j_comprobante) => "{$cf3j_comprobante->numeroFormateado()} ({$cf3j_comprobante->gestion})")->implode(', ');
        $cf3j_resto = $cf3j_unicos->count() - 5;

        return "{$cf3j_texto}: {$cf3j_numeros}".($cf3j_resto > 0 ? " y {$cf3j_resto} más" : '').'.';
    }

    // Suma de deudas en centavos
    private static function sumaPartidas(): Builder
    {
        return PartidaPorCobrar::query()->selectRaw('coalesce(sum('.PartidaPorCobrar::enCentavos('partidas_por_cobrar.monto').'), 0)');
    }

    // Suma de cobros en centavos, con la cuenta de su partida
    private static function sumaCobros(): Builder
    {
        return CobroPartida::query()
            ->join('partidas_por_cobrar', 'partidas_por_cobrar.id', '=', 'cobros_partida.partida_id')
            ->selectRaw('coalesce(sum('.PartidaPorCobrar::enCentavos('cobros_partida.monto').'), 0)');
    }
}
