<?php

namespace App\Http\Controllers;

use App\Exports\PlanCuentasExportador;
use App\Http\Controllers\Concerns\CambiaEstado;
use App\Http\Requests\StoreCuentaRequest;
use App\Http\Requests\UpdateCuentaRequest;
use App\Models\Cuenta;
use App\Support\Auditoria;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

// Plan de cuentas: árbol de hasta 6 niveles (el 6 en bloques del nivel 5); el nivel 1 es fijo y solo las hojas aceptan movimientos
class CuentaController extends Controller implements HasMiddleware
{
    use CambiaEstado;

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:plan_cuentas.ver', only: ['index', 'show']),
            new Middleware('permission:plan_cuentas.crear', only: ['create', 'store']),
            new Middleware('permission:plan_cuentas.editar', only: ['edit', 'update']),
            new Middleware('permission:plan_cuentas.desactivar', only: ['cambiarEstado']),
            new Middleware('permission:plan_cuentas.eliminar', only: ['destroy']),
            new Middleware('permission:plan_cuentas.exportar', only: ['exportar']),
        ];
    }

    public function index(): Response
    {
        // El plan completo (~500 cuentas) se envía de una vez: Vue arma el árbol y filtra
        $cf3j_cuentas = Cuenta::query()
            ->withCount('hijas')
            ->orderBy('codigo_cuenta')
            ->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'cuenta_padre_id', 'acepta_movimiento', 'estado'])
            // Solo los padres de bloque del nivel 5 (100 … 900) muestran «Agregar subcuenta»
            ->each(fn (Cuenta $cf3j_cuenta) => $cf3j_cuenta->setAttribute('puede_tener_hijas', $cf3j_cuenta->puedeTenerHijas()));

        return Inertia::render('cuentas/Index', [
            'cuentas' => $cf3j_cuentas,
            'nivelMaximo' => Cuenta::NIVEL_MAXIMO,
        ]);
    }

    // Ficha de solo lectura de cualquier cuenta (también las de nivel 1 y las desactivadas)
    public function show(Cuenta $cuenta): Response
    {
        return Inertia::render('cuentas/Show', [
            'cuenta' => $cuenta->only('id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'acepta_movimiento', 'estado'),
            // Actividad en el estado de flujo de efectivo; null si la cuenta no se clasifica
            'flujo' => Cuenta::FLUJOS_EFECTIVO[$cuenta->flujo_efectivo] ?? null,
            'padre' => $cuenta->padre?->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'estado'),
            'subcuentas' => $cuenta->hijas()
                ->orderBy('codigo_cuenta')
                ->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'acepta_movimiento', 'estado']),
        ]);
    }

    // Descarga el plan de cuentas (activas, desactivadas o todas) en el formato pedido (csv, xlsx o pdf)
    public function exportar(Request $cf3j_peticion, string $formato, PlanCuentasExportador $cf3j_exportador): SymfonyResponse
    {
        $cf3j_alcance = $cf3j_peticion->query('alcance', PlanCuentasExportador::ALCANCE_TODAS);
        abort_unless(is_string($cf3j_alcance) && array_key_exists($cf3j_alcance, PlanCuentasExportador::ALCANCES), 404);

        return match ($formato) {
            'csv' => $cf3j_exportador->csv($cf3j_alcance),
            'xlsx' => $cf3j_exportador->excel($cf3j_alcance),
            'pdf' => $cf3j_exportador->pdf($cf3j_alcance),
        };
    }

    public function create(Request $cf3j_peticion): Response|RedirectResponse
    {
        $cf3j_cuentaPadre = Cuenta::findOrFail($cf3j_peticion->integer('padre'));

        if (! $cf3j_cuentaPadre->puedeTenerHijas() || $cf3j_cuentaPadre->tieneMovimientos()) {
            Inertia::flash('error', "No se pueden crear subcuentas en la cuenta {$cf3j_cuentaPadre->codigo_cuenta}."
                .($cf3j_cuentaPadre->nivel === Cuenta::NIVEL_BLOQUES ? ' En el nivel 5 solo las cuentas 100, 200 … 900 tienen subcuentas.' : ''));

            return to_route('plan_cuentas.index');
        }

        $cf3j_codigo = $cf3j_cuentaPadre->siguienteCodigoHijo();

        // Sin correlativos libres no tiene sentido abrir el formulario; si solo quedan padres de bloque, se abre sin sugerencia
        if ($cf3j_cuentaPadre->correlativosLibres() === []) {
            Inertia::flash('error', $cf3j_cuentaPadre->errorSinSugerencia());

            return to_route('plan_cuentas.index');
        }

        return Inertia::render('cuentas/Create', [
            'padre' => $cf3j_cuentaPadre->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'acepta_movimiento'),
            'nivel' => $cf3j_cuentaPadre->nivel + 1,
            // Sugerencia que el usuario puede cambiar, y los correlativos ya usados para avisar al escribir
            'prefijo' => $cf3j_cuentaPadre->prefijoHijas(),
            'correlativoSugerido' => substr((string) $cf3j_codigo, strlen($cf3j_cuentaPadre->prefijoHijas())),
            'avisoSinSugerencia' => (string) $cf3j_cuentaPadre->errorSinSugerencia(),
            // Clasificación del flujo de efectivo: por defecto, la de la cuenta padre
            'flujos' => $cf3j_cuentaPadre->llevaFlujo() ? Cuenta::FLUJOS_EFECTIVO : null,
            'flujoSugerido' => $cf3j_cuentaPadre->flujo_efectivo,
            'digitos' => Cuenta::DIGITOS_POR_NIVEL[$cf3j_cuentaPadre->nivel + 1],
            'ocupados' => $this->correlativosOcupados($cf3j_cuentaPadre),
            ...$this->reglaCorrelativo($cf3j_cuentaPadre),
        ]);
    }

    public function store(StoreCuentaRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_cuentaNueva = DB::transaction(function () use ($cf3j_peticion) {
            // Bloquea al padre para que dos usuarios no generen ni elijan el mismo código a la vez
            $cf3j_cuentaPadre = Cuenta::lockForUpdate()->findOrFail($cf3j_peticion->integer('cuenta_padre_id'));

            // Vuelve a revisar al padre ya bloqueado: pudo recibir movimientos o desactivarse mientras se llenaba el formulario
            if (! $cf3j_cuentaPadre->puedeTenerHijas() || $cf3j_cuentaPadre->tieneMovimientos()) {
                return 'La cuenta padre se desactivó o ya tiene movimientos: no se le pueden crear subcuentas.';
            }

            // El correlativo escrito por el usuario o, si lo dejó vacío, el sugerido
            $cf3j_correlativo = $cf3j_peticion->validated('correlativo');
            $cf3j_codigo = filled($cf3j_correlativo) ? $cf3j_cuentaPadre->codigoHijo($cf3j_correlativo) : $cf3j_cuentaPadre->siguienteCodigoHijo();

            // Se vuelve a revisar dentro del bloqueo por si otro usuario lo tomó mientras tanto
            if ($cf3j_codigo === null) {
                return $cf3j_cuentaPadre->errorSinSugerencia();
            }
            if ($cf3j_error = Cuenta::errorCodigoOcupado($cf3j_codigo)) {
                return $cf3j_error;
            }

            $cf3j_cuentaNueva = new Cuenta([
                'codigo_cuenta' => $cf3j_codigo,
                'nombre_cuenta' => $cf3j_peticion->validated('nombre_cuenta'),
                'descripcion_uso' => $cf3j_peticion->validated('descripcion_uso'),
                'nivel' => $cf3j_cuentaPadre->nivel + 1,
                'cuenta_padre_id' => $cf3j_cuentaPadre->id,
                // Sin elegirla, hereda la clasificación de su cuenta padre
                'flujo_efectivo' => $cf3j_cuentaPadre->llevaFlujo() ? $cf3j_peticion->validated('flujo_efectivo') ?? $cf3j_cuentaPadre->flujo_efectivo : null,
                'estado' => true,
            ]);
            // Una cuenta nueva es hoja y recibe movimientos, salvo un padre de bloque (100 … 900)
            $cf3j_cuentaNueva->acepta_movimiento = $cf3j_cuentaNueva->puedeAceptarMovimientos();
            $cf3j_cuentaNueva->save();

            // El padre deja de ser hoja: ya no recibe movimientos
            $cf3j_cuentaPadre->update(['acepta_movimiento' => false]);
            Auditoria::registrar('CREAR', $cf3j_cuentaNueva, [], Auditoria::foto($cf3j_cuentaNueva));

            return $cf3j_cuentaNueva;
        });

        if (is_string($cf3j_cuentaNueva)) {
            return back()->withErrors(['correlativo' => $cf3j_cuentaNueva]);
        }

        Inertia::flash('success', "Cuenta {$cf3j_cuentaNueva->codigo_cuenta} creada correctamente.");

        return to_route('plan_cuentas.index');
    }

    public function edit(Cuenta $cuenta): Response|RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $cf3j_puedeCambiarCodigo = $cuenta->puedeCambiarCodigo();

        return Inertia::render('cuentas/Edit', [
            'cuenta' => [
                ...$cuenta->only('id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'acepta_movimiento', 'flujo_efectivo', 'estado'),
                'correlativo' => $cuenta->correlativo(),
            ],
            'padre' => $cuenta->padre?->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel'),
            // El correlativo solo se edita en cuentas sin subcuentas ni movimientos
            'puedeCambiarCodigo' => $cf3j_puedeCambiarCodigo,
            // Solo se clasifican las cuentas de movimiento de activo, pasivo y patrimonio
            'flujos' => $cuenta->acepta_movimiento && $cuenta->llevaFlujo() ? Cuenta::FLUJOS_EFECTIVO : null,
            'prefijo' => $cuenta->padre?->prefijoHijas(),
            'ocupados' => $cf3j_puedeCambiarCodigo ? $this->correlativosOcupados($cuenta->padre, $cuenta) : [],
            ...($cuenta->padre ? $this->reglaCorrelativo($cuenta->padre) : ['permitidos' => [], 'reglaCorrelativo' => '']),
        ]);
    }

    public function update(UpdateCuentaRequest $cf3j_peticion, Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $cf3j_correlativo = $cf3j_peticion->validated('correlativo');
        $cf3j_cambiaCodigo = filled($cf3j_correlativo) && $cf3j_correlativo !== $cuenta->correlativo();

        $cf3j_error = DB::transaction(function () use ($cf3j_peticion, $cuenta, $cf3j_correlativo, $cf3j_cambiaCodigo) {
            $cf3j_datosCuenta = $cf3j_peticion->safe()->only(['nombre_cuenta', 'descripcion_uso', 'flujo_efectivo']);

            if ($cf3j_cambiaCodigo) {
                // Mismo orden de bloqueo que store y destroy: padre y luego la cuenta
                $cf3j_cuentaPadre = Cuenta::lockForUpdate()->findOrFail($cuenta->cuenta_padre_id);
                Cuenta::lockForUpdate()->findOrFail($cuenta->id);

                if (! $cuenta->puedeCambiarCodigo()) {
                    return 'El código solo se puede cambiar en una cuenta sin subcuentas ni movimientos.';
                }

                $cf3j_codigo = $cf3j_cuentaPadre->codigoHijo($cf3j_correlativo);
                if ($cf3j_error = Cuenta::errorCodigoOcupado($cf3j_codigo, $cuenta->id)) {
                    return $cf3j_error;
                }

                $cf3j_datosCuenta['codigo_cuenta'] = $cf3j_codigo;
            }

            $cf3j_fotoAntes = Auditoria::foto(Cuenta::lockForUpdate()->findOrFail($cuenta->id));
            $cuenta->fill($cf3j_datosCuenta);
            // Con otro código puede pasar a ser padre de bloque (no recibe movimientos) o dejar de serlo
            if ($cf3j_cambiaCodigo) {
                $cuenta->acepta_movimiento = $cuenta->puedeAceptarMovimientos();
            }
            $cuenta->save();
            Auditoria::registrar('EDITAR', $cuenta, $cf3j_fotoAntes, Auditoria::foto($cuenta->refresh()));

            return null;
        });

        if ($cf3j_error) {
            return back()->withErrors(['correlativo' => $cf3j_error]);
        }

        Inertia::flash('success', "Cuenta {$cuenta->codigo_cuenta} actualizada correctamente.");

        return to_route('plan_cuentas.index');
    }

    // Desactiva la cuenta con todas sus subcuentas; al activar, con ellas o sola (?subcuentas=0)
    public function cambiarEstado(Request $cf3j_peticion, Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        if ($this->yaTieneEstado($cf3j_peticion, $cuenta)) {
            return back();
        }

        $cf3j_activar = ! $cuenta->estado;

        if ($cf3j_activar && ! $cuenta->padre->estado) {
            Inertia::flash('error', 'No se puede activar: la cuenta padre está desactivada.');

            return back();
        }

        // Desactivar alcanza siempre a toda la rama; al activar, el usuario elige si también activa las subcuentas
        $cf3j_conSubcuentas = ! $cf3j_activar || $cf3j_peticion->boolean('subcuentas', true);

        DB::transaction(function () use ($cuenta, $cf3j_activar, $cf3j_conSubcuentas) {
            // Solo las que cambian de estado: son las que se anotan en la auditoría
            $cf3j_afectadas = Cuenta::query()
                ->whereKey($cf3j_conSubcuentas ? [$cuenta->id, ...$cuenta->idsDescendientes()] : [$cuenta->id])
                ->where('estado', ! $cf3j_activar)
                ->orderBy('codigo_cuenta')
                ->lockForUpdate()
                ->pluck('codigo_cuenta', 'id');

            Cuenta::query()->whereKey($cf3j_afectadas->keys())->update(['estado' => $cf3j_activar]);

            $cf3j_estados = fn (bool $cf3j_estado) => ['estado' => $cf3j_estado ? 'ACTIVO' : 'INACTIVO'];
            Auditoria::registrar(
                $cf3j_activar ? 'ACTIVAR' : 'DESACTIVAR',
                $cuenta,
                $cf3j_afectadas->has($cuenta->id) ? $cf3j_estados(! $cf3j_activar) : [],
                [...($cf3j_afectadas->has($cuenta->id) ? $cf3j_estados($cf3j_activar) : []), 'subcuentas' => $cf3j_afectadas->except($cuenta->id)->implode(', ')],
            );
        });

        Inertia::flash('success', match (true) {
            ! $cf3j_activar => "Cuenta {$cuenta->codigo_cuenta} y sus subcuentas desactivadas.",
            $cf3j_conSubcuentas => "Cuenta {$cuenta->codigo_cuenta} y sus subcuentas activadas.",
            default => "Cuenta {$cuenta->codigo_cuenta} activada; sus subcuentas siguen desactivadas.",
        });

        return back();
    }

    // Solo se elimina una cuenta sin subcuentas ni movimientos (las usadas se desactivan y conservan su código)
    public function destroy(Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $cf3j_error = DB::transaction(function () use ($cuenta) {
            // Bloquea al padre y a la cuenta (en ese orden, como store): nadie le crea subcuentas mientras se revisa
            $cf3j_cuentaPadre = Cuenta::lockForUpdate()->findOrFail($cuenta->cuenta_padre_id);
            Cuenta::lockForUpdate()->findOrFail($cuenta->id);

            if ($cuenta->hijas()->exists()) {
                return 'No se puede eliminar: la cuenta tiene subcuentas.';
            }

            if ($cuenta->tieneMovimientos()) {
                return 'No se puede eliminar: la cuenta tiene movimientos registrados. Puede desactivarla.';
            }

            $cf3j_fotoAntes = Auditoria::foto($cuenta->refresh());
            $cuenta->delete();
            Auditoria::registrar('ELIMINAR', $cuenta, $cf3j_fotoAntes, []);

            // Si el padre se quedó sin subcuentas vuelve a ser hoja y acepta movimientos (salvo el nivel 1 y los padres de bloque)
            if ($cf3j_cuentaPadre->puedeAceptarMovimientos() && ! $cf3j_cuentaPadre->hijas()->exists()) {
                $cf3j_cuentaPadre->update(['acepta_movimiento' => true]);
            }

            return null;
        });

        if ($cf3j_error) {
            Inertia::flash('error', $cf3j_error);

            return back();
        }

        Inertia::flash('success', "Cuenta {$cuenta->codigo_cuenta} eliminada. Su código queda libre para una nueva subcuenta.");

        return back();
    }

    // Correlativos válidos para las subcuentas y el mensaje si se escribe otro (mismo texto que Cuenta::errorCorrelativo)
    private function reglaCorrelativo(Cuenta $cf3j_cuentaPadre): array
    {
        $cf3j_digitos = Cuenta::DIGITOS_POR_NIVEL[$cf3j_cuentaPadre->nivel + 1] ?? 0;

        return [
            'permitidos' => array_map(fn (int $cf3j_numero) => str_pad((string) $cf3j_numero, $cf3j_digitos, '0', STR_PAD_LEFT), $cf3j_cuentaPadre->correlativosPermitidos()),
            'reglaCorrelativo' => (string) $cf3j_cuentaPadre->errorCorrelativo(0),
        ];
    }

    // Códigos ya usados con el prefijo de las subcuentas (menos $cf3j_cuentaActual) para avisar en el formulario si se repite uno
    private function correlativosOcupados(Cuenta $cf3j_cuentaPadre, ?Cuenta $cf3j_cuentaActual = null): array
    {
        $cf3j_prefijo = $cf3j_cuentaPadre->prefijoHijas();
        $cf3j_digitos = Cuenta::DIGITOS_POR_NIVEL[$cf3j_cuentaPadre->nivel + 1] ?? 0;

        return Cuenta::query()
            ->where('codigo_cuenta', 'like', $cf3j_prefijo.str_repeat('_', $cf3j_digitos))
            ->when($cf3j_cuentaActual, fn ($cf3j_consulta) => $cf3j_consulta->whereKeyNot($cf3j_cuentaActual->id))
            ->orderBy('codigo_cuenta')
            ->get(['codigo_cuenta', 'nombre_cuenta', 'estado', 'nivel'])
            ->map(fn (Cuenta $cf3j_cuentaHija) => [
                'correlativo' => substr($cf3j_cuentaHija->codigo_cuenta, strlen($cf3j_prefijo)),
                'codigo' => $cf3j_cuentaHija->codigo_cuenta,
                'nombre' => $cf3j_cuentaHija->nombre_cuenta,
                'estado' => $cf3j_cuentaHija->estado,
            ])
            ->all();
    }

    private function cuentaBloqueada(): RedirectResponse
    {
        Inertia::flash('error', 'Las cuentas de nivel 1 son fijas y no se pueden modificar.');

        return to_route('plan_cuentas.index');
    }
}
