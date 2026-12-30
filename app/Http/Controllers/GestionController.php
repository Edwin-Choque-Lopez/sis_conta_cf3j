<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReabrirGestionRequest;
use App\Models\Comprobante;
use App\Models\Gestion;
use App\Support\Seguimiento;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// Gestiones (años contables): ver la en curso y la anterior, cerrar la anterior a mano y reabrirla
class GestionController extends Controller implements HasMiddleware
{
    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:gestiones.ver', only: ['index']),
            new Middleware('permission:gestiones.cerrar', only: ['cerrar']),
            new Middleware('permission:gestiones.reabrir', only: ['reabrir']),
        ];
    }

    // La gestión en curso y la anterior, con su estado, sus comprobantes y lo que falta para cerrarla
    public function index(): Response
    {
        return Inertia::render('gestiones/Index', [
            'gestiones' => array_map(fn (int $cf3j_anio) => $this->datosGestion($cf3j_anio), Gestion::aniosVisibles()),
            'minMotivo' => Comprobante::MIN_GLOSA,
            'maxMotivo' => Comprobante::MAX_GLOSA,
        ]);
    }

    // Cierra a mano la gestión anterior: solo si todos sus comprobantes vigentes tienen su escaneado
    public function cerrar(Request $cf3j_peticion, int $anio): RedirectResponse
    {
        if ($anio !== Gestion::anioAnterior()) {
            Inertia::flash('error', Gestion::ERROR_SOLO_ANTERIOR);

            return back();
        }

        // Con la fila bloqueada nadie registra, edita ni cierra la gestión a la vez
        $cf3j_error = Gestion::conBloqueo($anio, function (Gestion $cf3j_gestion) use ($anio, $cf3j_peticion) {
            if ($cf3j_gestion->esCerrada()) {
                return Gestion::ERROR_YA_CERRADA;
            }

            $cf3j_faltan = $cf3j_gestion->comprobantesSinEscaneado();

            if ($cf3j_faltan > 0) {
                return "No se puede cerrar la gestión {$anio}: ".($cf3j_faltan === 1 ? 'falta 1 comprobante vigente' : "faltan {$cf3j_faltan} comprobantes vigentes")
                    .' sin su escaneado firmado.';
            }

            $cf3j_gestion->cerrar('MANUAL', $cf3j_peticion->user()->id);

            return null;
        });

        Inertia::flash($cf3j_error ? 'error' : 'success', $cf3j_error ?? "Gestión {$anio} cerrada: sus comprobantes solo se consultan.");

        return back();
    }

    // Reabre la gestión anterior con un motivo; se vuelve a cerrar sola un mes después (nunca antes del 1 de julio)
    public function reabrir(ReabrirGestionRequest $cf3j_peticion, int $anio): RedirectResponse
    {
        if ($anio !== Gestion::anioAnterior()) {
            Inertia::flash('error', Gestion::ERROR_SOLO_ANTERIOR);

            return back();
        }

        $cf3j_gestion = Gestion::conBloqueo($anio, function (Gestion $cf3j_gestion) use ($cf3j_peticion) {
            if (! $cf3j_gestion->esCerrada()) {
                return null;
            }

            $cf3j_fotoAntes = Seguimiento::foto($cf3j_gestion);
            $cf3j_gestion->update([
                'estado' => Gestion::ESTADO_ABIERTA,
                'reabierta_por' => $cf3j_peticion->user()->id,
                'reabierta_en' => now(),
                'motivo_reapertura' => $cf3j_peticion->validated('motivo'),
            ]);
            Seguimiento::registrar('REABRIR', $cf3j_gestion, $cf3j_fotoAntes, Seguimiento::foto($cf3j_gestion), $cf3j_gestion->motivo_reapertura);

            return $cf3j_gestion;
        });

        if ($cf3j_gestion === null) {
            Inertia::flash('error', Gestion::ERROR_YA_ABIERTA);
        } else {
            Inertia::flash('success', "Gestión {$anio} reabierta. Se cerrará automáticamente el ".$cf3j_gestion->fechaCierreAutomatico()->format('d/m/Y').' si no se cierra antes.');
        }

        return back();
    }

    // Datos de una gestión para la pantalla (sin fila todavía: abierta y sin historial)
    private function datosGestion(int $cf3j_anio): array
    {
        $cf3j_gestion = Gestion::query()->with(['cerradaPor.personal', 'reabiertaPor.personal'])->firstOrNew(['anio' => $cf3j_anio], ['estado' => Gestion::ESTADO_ABIERTA]);
        $cf3j_esAnterior = $cf3j_anio === Gestion::anioAnterior();
        $cf3j_porTipo = $this->conteoPorTipo($cf3j_anio);
        $cf3j_totales = [
            'vigentes' => array_sum(array_column($cf3j_porTipo, 'vigentes')),
            'anulados' => array_sum(array_column($cf3j_porTipo, 'anulados')),
            'sin_escaneado' => array_sum(array_column($cf3j_porTipo, 'sin_escaneado')),
        ];

        return [
            'anio' => $cf3j_anio,
            'es_anterior' => $cf3j_esAnterior,
            'cerrada' => $cf3j_gestion->esCerrada(),
            'tipo_cierre' => Gestion::TIPOS_CIERRE[$cf3j_gestion->tipo_cierre] ?? null,
            'cerrada_por' => $cf3j_gestion->cerradaPor?->nombreVisible(),
            'cerrada_en' => $cf3j_gestion->cerrada_en?->format('d/m/Y H:i'),
            'reabierta_por' => $cf3j_gestion->reabiertaPor?->nombreVisible(),
            'reabierta_en' => $cf3j_gestion->reabierta_en?->format('d/m/Y H:i'),
            'motivo_reapertura' => $cf3j_gestion->motivo_reapertura,
            // Solo la anterior abierta tiene fecha de cierre automático
            'cierre_automatico' => $cf3j_esAnterior && ! $cf3j_gestion->esCerrada() ? $cf3j_gestion->fechaCierreAutomatico()->format('d/m/Y') : null,
            'por_tipo' => $cf3j_porTipo,
            'totales' => $cf3j_totales,
            'puede_cerrar' => $cf3j_esAnterior && ! $cf3j_gestion->esCerrada() && $cf3j_totales['sin_escaneado'] === 0,
            'puede_reabrir' => $cf3j_esAnterior && $cf3j_gestion->esCerrada(),
        ];
    }

    // Comprobantes de la gestión por tipo: vigentes, anulados y vigentes sin escaneado (en cero si no hay)
    private function conteoPorTipo(int $cf3j_anio): array
    {
        $cf3j_conteo = Comprobante::query()
            ->leftJoin('comprobantes_escaneados', 'comprobantes_escaneados.comprobante_id', '=', 'comprobantes.id')
            ->where('gestion', $cf3j_anio)
            ->selectRaw('tipo_comprobante, estado, count(*) as total, count(comprobantes_escaneados.id) as con_escaneado')
            ->groupBy('tipo_comprobante', 'estado')
            ->toBase()->get()
            ->keyBy(fn (object $cf3j_fila) => "{$cf3j_fila->tipo_comprobante}-{$cf3j_fila->estado}");

        return array_map(function (string $cf3j_tipo) use ($cf3j_conteo) {
            $cf3j_vigentes = $cf3j_conteo->get($cf3j_tipo.'-'.Comprobante::ESTADO_VIGENTE);
            $cf3j_anulados = $cf3j_conteo->get($cf3j_tipo.'-'.Comprobante::ESTADO_ANULADO);

            return [
                'tipo' => $cf3j_tipo,
                'vigentes' => (int) $cf3j_vigentes?->total,
                'anulados' => (int) $cf3j_anulados?->total,
                'sin_escaneado' => (int) $cf3j_vigentes?->total - (int) $cf3j_vigentes?->con_escaneado,
            ];
        }, array_keys(Comprobante::TIPOS));
    }
}
