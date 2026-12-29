<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReabrirGestionRequest;
use App\Models\Comprobante;
use App\Models\Gestion;
use App\Models\Usuario;
use App\Support\Auditoria;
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

            $cf3j_fotoAntes = Auditoria::foto($cf3j_gestion);
            $cf3j_gestion->update([
                'estado' => Gestion::ESTADO_ABIERTA,
                'reabierta_por' => $cf3j_peticion->user()->id,
                'reabierta_en' => now(),
                'motivo_reapertura' => $cf3j_peticion->validated('motivo'),
            ]);
            Auditoria::registrar('REABRIR', $cf3j_gestion, $cf3j_fotoAntes, Auditoria::foto($cf3j_gestion), $cf3j_gestion->motivo_reapertura);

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
        $cf3j_conteo = Comprobante::query()->where('gestion', $cf3j_anio)
            ->selectRaw('estado, count(*) as total')
            ->groupBy('estado')
            ->pluck('total', 'estado');
        $cf3j_sinEscaneado = $cf3j_gestion->comprobantesSinEscaneado();

        return [
            'anio' => $cf3j_anio,
            'es_anterior' => $cf3j_esAnterior,
            'cerrada' => $cf3j_gestion->esCerrada(),
            'tipo_cierre' => Gestion::TIPOS_CIERRE[$cf3j_gestion->tipo_cierre] ?? null,
            'cerrada_por' => $this->nombreUsuario($cf3j_gestion->cerradaPor),
            'cerrada_en' => $cf3j_gestion->cerrada_en?->format('d/m/Y H:i'),
            'reabierta_por' => $this->nombreUsuario($cf3j_gestion->reabiertaPor),
            'reabierta_en' => $cf3j_gestion->reabierta_en?->format('d/m/Y H:i'),
            'motivo_reapertura' => $cf3j_gestion->motivo_reapertura,
            // Solo la anterior abierta tiene fecha de cierre automático
            'cierre_automatico' => $cf3j_esAnterior && ! $cf3j_gestion->esCerrada() ? $cf3j_gestion->fechaCierreAutomatico()->format('d/m/Y') : null,
            'vigentes' => (int) ($cf3j_conteo[Comprobante::ESTADO_VIGENTE] ?? 0),
            'anulados' => (int) ($cf3j_conteo[Comprobante::ESTADO_ANULADO] ?? 0),
            'sin_escaneado' => $cf3j_sinEscaneado,
            'puede_cerrar' => $cf3j_esAnterior && ! $cf3j_gestion->esCerrada() && $cf3j_sinEscaneado === 0,
            'puede_reabrir' => $cf3j_esAnterior && $cf3j_gestion->esCerrada(),
        ];
    }

    // Nombre del personal del usuario (o null)
    private function nombreUsuario(?Usuario $cf3j_usuario): ?string
    {
        return $cf3j_usuario?->personal?->nombre_completo;
    }
}
