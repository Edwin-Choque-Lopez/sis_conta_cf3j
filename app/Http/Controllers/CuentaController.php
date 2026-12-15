<?php

namespace App\Http\Controllers;

use App\Exports\PlanCuentasExportador;
use App\Http\Requests\StoreCuentaRequest;
use App\Http\Requests\UpdateCuentaRequest;
use App\Models\Cuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

// Plan de cuentas: árbol de hasta 7 niveles; el nivel 1 es fijo y solo las hojas aceptan movimientos
class CuentaController extends Controller implements HasMiddleware
{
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
        $cuentas = Cuenta::query()
            ->withCount('hijas')
            ->orderBy('codigo_cuenta')
            ->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'cuenta_padre_id', 'acepta_movimiento', 'estado']);

        return Inertia::render('cuentas/Index', [
            'cuentas' => $cuentas,
            'nivelMaximo' => Cuenta::NIVEL_MAXIMO,
        ]);
    }

    // Ficha de solo lectura de cualquier cuenta (también las de nivel 1 y las desactivadas)
    public function show(Cuenta $cuenta): Response
    {
        return Inertia::render('cuentas/Show', [
            'cuenta' => $cuenta->only('id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'acepta_movimiento', 'estado'),
            'padre' => $cuenta->padre?->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'estado'),
            'subcuentas' => $cuenta->hijas()
                ->orderBy('codigo_cuenta')
                ->get(['id', 'codigo_cuenta', 'nombre_cuenta', 'acepta_movimiento', 'estado']),
        ]);
    }

    // Descarga el plan de cuentas (activas, desactivadas o todas) en el formato pedido (csv, xlsx o pdf)
    public function exportar(Request $request, string $formato, PlanCuentasExportador $exportador): SymfonyResponse
    {
        $alcance = $request->string('alcance', PlanCuentasExportador::ALCANCE_TODAS)->value();
        abort_unless(array_key_exists($alcance, PlanCuentasExportador::ALCANCES), 404);

        return match ($formato) {
            'csv' => $exportador->csv($alcance),
            'xlsx' => $exportador->excel($alcance),
            'pdf' => $exportador->pdf($alcance),
        };
    }

    public function create(Request $request): Response|RedirectResponse
    {
        $padre = Cuenta::findOrFail($request->integer('padre'));

        if (! $padre->puedeTenerHijas() || $padre->tieneMovimientos()) {
            Inertia::flash('error', "No se pueden crear subcuentas en la cuenta {$padre->codigo_cuenta}.");

            return to_route('plan_cuentas.index');
        }

        $codigo = $padre->siguienteCodigoHijo();

        return Inertia::render('cuentas/Create', [
            'padre' => $padre->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel', 'acepta_movimiento'),
            'codigo' => $codigo,
            'nivel' => $padre->nivel + 1,
            // Sugerencia que el usuario puede cambiar, y los correlativos ya usados para avisar al escribir
            'correlativoSugerido' => $codigo ? substr($codigo, strlen($padre->codigo_cuenta)) : '',
            'digitos' => Cuenta::DIGITOS_POR_NIVEL[$padre->nivel + 1],
            'ocupados' => $this->correlativosOcupados($padre),
        ]);
    }

    public function store(StoreCuentaRequest $request): RedirectResponse
    {
        $cuenta = DB::transaction(function () use ($request) {
            // Bloquea al padre para que dos usuarios no generen ni elijan el mismo código a la vez
            $padre = Cuenta::lockForUpdate()->findOrFail($request->integer('cuenta_padre_id'));

            // El correlativo escrito por el usuario o, si lo dejó vacío, el sugerido
            $correlativo = $request->validated('correlativo');
            $codigo = filled($correlativo) ? $padre->codigo_cuenta.$correlativo : $padre->siguienteCodigoHijo();

            // Se vuelve a revisar dentro del bloqueo por si otro usuario lo tomó mientras tanto
            if ($codigo === null) {
                return 'Se agotaron los códigos disponibles para subcuentas de esta cuenta.';
            }
            if ($error = Cuenta::errorCodigoOcupado($codigo)) {
                return $error;
            }

            $cuenta = Cuenta::create([
                'codigo_cuenta' => $codigo,
                'nombre_cuenta' => $request->validated('nombre_cuenta'),
                'descripcion_uso' => $request->validated('descripcion_uso'),
                'nivel' => $padre->nivel + 1,
                'cuenta_padre_id' => $padre->id,
                'acepta_movimiento' => true, // una cuenta nueva siempre es hoja
                'estado' => true,
            ]);

            // El padre deja de ser hoja: ya no recibe movimientos
            $padre->update(['acepta_movimiento' => false]);

            return $cuenta;
        });

        if (is_string($cuenta)) {
            return back()->withErrors(['correlativo' => $cuenta]);
        }

        Inertia::flash('success', "Cuenta {$cuenta->codigo_cuenta} creada correctamente.");

        return to_route('plan_cuentas.index');
    }

    public function edit(Cuenta $cuenta): Response|RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $puedeCambiarCodigo = $cuenta->puedeCambiarCodigo();

        return Inertia::render('cuentas/Edit', [
            'cuenta' => [
                ...$cuenta->only('id', 'codigo_cuenta', 'nombre_cuenta', 'descripcion_uso', 'nivel', 'acepta_movimiento', 'estado'),
                'correlativo' => $cuenta->correlativo(),
            ],
            'padre' => $cuenta->padre?->only('id', 'codigo_cuenta', 'nombre_cuenta', 'nivel'),
            // El correlativo solo se edita en cuentas sin subcuentas ni movimientos
            'puedeCambiarCodigo' => $puedeCambiarCodigo,
            'ocupados' => $puedeCambiarCodigo ? $this->correlativosOcupados($cuenta->padre, $cuenta) : [],
        ]);
    }

    public function update(UpdateCuentaRequest $request, Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $correlativo = $request->validated('correlativo');
        $cambiaCodigo = filled($correlativo) && $correlativo !== $cuenta->correlativo();

        $error = DB::transaction(function () use ($request, $cuenta, $correlativo, $cambiaCodigo) {
            $datos = $request->safe()->only(['nombre_cuenta', 'descripcion_uso']);

            if ($cambiaCodigo) {
                // Mismo orden de bloqueo que store y destroy: padre y luego la cuenta
                $padre = Cuenta::lockForUpdate()->findOrFail($cuenta->cuenta_padre_id);
                Cuenta::lockForUpdate()->findOrFail($cuenta->id);

                if (! $cuenta->puedeCambiarCodigo()) {
                    return 'El código solo se puede cambiar en una cuenta sin subcuentas ni movimientos.';
                }

                $codigo = $padre->codigo_cuenta.$correlativo;
                if ($error = Cuenta::errorCodigoOcupado($codigo, $cuenta->id)) {
                    return $error;
                }

                $datos['codigo_cuenta'] = $codigo;
            }

            $cuenta->update($datos);

            return null;
        });

        if ($error) {
            return back()->withErrors(['correlativo' => $error]);
        }

        Inertia::flash('success', "Cuenta {$cuenta->codigo_cuenta} actualizada correctamente.");

        return to_route('plan_cuentas.index');
    }

    // Activa o desactiva la cuenta junto con todas sus subcuentas
    public function cambiarEstado(Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $activar = ! $cuenta->estado;

        if ($activar && ! $cuenta->padre->estado) {
            Inertia::flash('error', 'No se puede activar: la cuenta padre está desactivada.');

            return back();
        }

        DB::transaction(function () use ($cuenta, $activar) {
            Cuenta::query()
                ->whereKey([$cuenta->id, ...$cuenta->idsDescendientes()])
                ->update(['estado' => $activar]);
        });

        Inertia::flash('success', $activar
            ? "Cuenta {$cuenta->codigo_cuenta} y sus subcuentas activadas."
            : "Cuenta {$cuenta->codigo_cuenta} y sus subcuentas desactivadas.");

        return back();
    }

    // Solo se elimina una cuenta sin subcuentas ni movimientos (las usadas se desactivan y conservan su código)
    public function destroy(Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->esBloqueada()) {
            return $this->cuentaBloqueada();
        }

        $error = DB::transaction(function () use ($cuenta) {
            // Bloquea al padre y a la cuenta (en ese orden, como store): nadie le crea subcuentas mientras se revisa
            $padre = Cuenta::lockForUpdate()->findOrFail($cuenta->cuenta_padre_id);
            Cuenta::lockForUpdate()->findOrFail($cuenta->id);

            if ($cuenta->hijas()->exists()) {
                return 'No se puede eliminar: la cuenta tiene subcuentas.';
            }

            if ($cuenta->tieneMovimientos()) {
                return 'No se puede eliminar: la cuenta tiene movimientos registrados. Puede desactivarla.';
            }

            $cuenta->delete();

            // Si el padre se quedó sin subcuentas vuelve a ser hoja y acepta movimientos (salvo el nivel 1)
            if (! $padre->esBloqueada() && ! $padre->hijas()->exists()) {
                $padre->update(['acepta_movimiento' => true]);
            }

            return null;
        });

        if ($error) {
            Inertia::flash('error', $error);

            return back();
        }

        Inertia::flash('success', "Cuenta {$cuenta->codigo_cuenta} eliminada. Su código queda libre para una nueva subcuenta.");

        return back();
    }

    // Correlativos de las subcuentas de $padre (menos $actual) para avisar en el formulario si se repite uno
    private function correlativosOcupados(Cuenta $padre, ?Cuenta $actual = null): array
    {
        return $padre->hijas()
            ->when($actual, fn ($query) => $query->whereKeyNot($actual->id))
            ->orderBy('codigo_cuenta')
            ->get(['codigo_cuenta', 'nombre_cuenta', 'estado', 'nivel'])
            ->map(fn (Cuenta $hija) => [
                'correlativo' => $hija->correlativo(),
                'codigo' => $hija->codigo_cuenta,
                'nombre' => $hija->nombre_cuenta,
                'estado' => $hija->estado,
            ])
            ->all();
    }

    private function cuentaBloqueada(): RedirectResponse
    {
        Inertia::flash('error', 'Las cuentas de nivel 1 son fijas y no se pueden modificar.');

        return to_route('plan_cuentas.index');
    }
}
