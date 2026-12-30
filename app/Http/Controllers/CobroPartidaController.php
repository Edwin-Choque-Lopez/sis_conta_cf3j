<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCobroPartidaRequest;
use App\Models\CobroPartida;
use App\Models\Comprobante;
use App\Models\Gestion;
use App\Models\PartidaPorCobrar;
use App\Support\EnlacesPartidas;
use App\Support\Montos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

// Cobros de las partidas: relaciona un comprobante con las deudas que paga (en todo o en parte) y deshace esa relación
class CobroPartidaController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [new Middleware('permission:partidas.cobrar')];
    }

    // Reparte el comprobante entre las deudas elegidas; ninguno supera su saldo ni lo que queda del comprobante
    public function store(StoreCobroPartidaRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_datos = $cf3j_peticion->validated();
        $cf3j_montos = collect($cf3j_datos['cobros'])->mapWithKeys(fn (array $cf3j_cobro) => [(int) $cf3j_cobro['partida_id'] => Montos::aCentavos($cf3j_cobro['monto'])]);
        $cf3j_gestion = Comprobante::query()->whereKey($cf3j_datos['comprobante_id'])->value('gestion');

        Gestion::conBloqueo($cf3j_gestion, function () use ($cf3j_datos, $cf3j_montos, $cf3j_peticion) {
            // Todos los bloqueos van antes de cualquier otra lectura, y siempre en el mismo orden
            $cf3j_comprobante = Comprobante::query()->lockForUpdate()->findOrFail($cf3j_datos['comprobante_id']);
            $cf3j_partidas = PartidaPorCobrar::query()->whereKey($cf3j_montos->keys())->orderBy('id')->lockForUpdate()->get();

            if ($cf3j_motivo = EnlacesPartidas::motivoNoEnlazable($cf3j_comprobante)) {
                throw ValidationException::withMessages(['comprobante_id' => $cf3j_motivo]);
            }

            if ($cf3j_partidas->count() !== $cf3j_montos->count()) {
                throw ValidationException::withMessages(['cobros' => 'Una de las deudas se eliminó: vuelva a abrir la página.']);
            }

            foreach ($cf3j_partidas->groupBy('cuenta_id') as $cf3j_cuentaId => $cf3j_grupo) {
                $cf3j_disponible = EnlacesPartidas::disponible($cf3j_comprobante->id, $cf3j_cuentaId)['haber'];

                if ($cf3j_grupo->sum(fn (PartidaPorCobrar $cf3j_partida) => $cf3j_montos[$cf3j_partida->id]) > $cf3j_disponible) {
                    throw ValidationException::withMessages(['cobros' => 'Al comprobante solo le quedan '.Montos::mostrar($cf3j_disponible).' Bs. por enlazar en la cuenta de la deuda.']);
                }
            }

            foreach ($cf3j_partidas as $cf3j_partida) {
                if ($cf3j_error = $this->errorCobro($cf3j_partida, $cf3j_comprobante, $cf3j_montos[$cf3j_partida->id])) {
                    throw ValidationException::withMessages(['cobros' => $cf3j_error]);
                }

                // Si el comprobante ya cobraba una parte de esta deuda, se suma a ese cobro
                $cf3j_cobro = CobroPartida::query()->firstOrNew(['partida_id' => $cf3j_partida->id, 'comprobante_id' => $cf3j_comprobante->id]);
                $cf3j_cobro->fill([
                    'monto' => Montos::desdeCentavos(Montos::aCentavos($cf3j_cobro->monto) + $cf3j_montos[$cf3j_partida->id]),
                    'usuario_id' => $cf3j_peticion->user()->id,
                    'registrado_en' => now(),
                ])->save();
            }
        });

        Inertia::flash('success', $cf3j_montos->count() === 1 ? 'Cobro registrado.' : "Cobro repartido entre {$cf3j_montos->count()} deudas.");

        return back();
    }

    // Quita el cobro: la deuda vuelve a quedar pendiente y el comprobante, sin enlazar (sus asientos no cambian)
    public function destroy(CobroPartida $cobro): RedirectResponse
    {
        $cf3j_error = Gestion::conBloqueo($cobro->comprobante->gestion, function (Gestion $cf3j_gestion) use ($cobro) {
            if ($cf3j_motivo = PartidaPorCobrar::motivoGestion($cf3j_gestion->anio)) {
                return $cf3j_motivo;
            }

            CobroPartida::query()->whereKey($cobro->id)->delete();

            return null;
        });

        Inertia::flash($cf3j_error ? 'error' : 'success', $cf3j_error ?? 'Cobro quitado: la deuda vuelve a estar pendiente.');

        return back();
    }

    // Motivo por el que el comprobante no puede cobrar esa deuda; null si puede
    private function errorCobro(PartidaPorCobrar $cf3j_partida, Comprobante $cf3j_comprobante, int $cf3j_monto): ?string
    {
        $cf3j_nombre = "La deuda de {$cf3j_partida->nombreDeudor()} ({$cf3j_partida->textoDocumento()})";
        $cf3j_saldo = $cf3j_partida->saldoCentavos();

        return match (true) {
            (bool) $cf3j_partida->comprobante?->esAnulado() => "{$cf3j_nombre} ya no cuenta: su comprobante está anulado.",
            $cf3j_partida->comprobante_id === $cf3j_comprobante->id => "{$cf3j_nombre} nació de este mismo comprobante.",
            $cf3j_comprobante->fecha->lt($cf3j_partida->fechaDeuda()) => "{$cf3j_nombre} es posterior al cobro.",
            $cf3j_monto > $cf3j_saldo => "{$cf3j_nombre} solo tiene ".Montos::mostrar($cf3j_saldo).' Bs. por cobrar.',
            default => null,
        };
    }
}
