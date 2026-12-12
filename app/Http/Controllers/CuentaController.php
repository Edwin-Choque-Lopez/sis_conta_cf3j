<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreCuentaRequest;
use App\Http\Requests\UpdateCuentaRequest;
use App\Models\Cuenta;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// [EJEMPLO] CRUD del plan de cuentas: patrón a repetir en cada módulo
class CuentaController extends Controller implements HasMiddleware
{
    /**
     * Permisos de Spatie requeridos por cada acción.
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:cuentas.ver', only: ['index']),
            new Middleware('permission:cuentas.crear', only: ['create', 'store']),
            new Middleware('permission:cuentas.editar', only: ['edit', 'update']),
            new Middleware('permission:cuentas.eliminar', only: ['destroy']),
        ];
    }

    public function index(Request $request): Response
    {
        $cuentas = Cuenta::query()
            ->when($request->string('buscar')->trim()->value(), function ($query, $buscar) {
                $query->where(fn ($q) => $q
                    ->where('codigo', 'like', "%{$buscar}%")
                    ->orWhere('nombre', 'like', "%{$buscar}%"));
            })
            ->orderBy('codigo')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('cuentas/Index', [
            'cuentas' => $cuentas,
            'filtros' => $request->only('buscar'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('cuentas/Create', [
            'padres' => $this->cuentasPadre(),
        ]);
    }

    public function store(StoreCuentaRequest $request): RedirectResponse
    {
        Cuenta::create($request->validated());

        Inertia::flash('success', 'Cuenta creada correctamente.');

        return to_route('cuentas.index');
    }

    public function edit(Cuenta $cuenta): Response
    {
        return Inertia::render('cuentas/Edit', [
            'cuenta' => $cuenta,
            'padres' => $this->cuentasPadre($cuenta),
        ]);
    }

    public function update(UpdateCuentaRequest $request, Cuenta $cuenta): RedirectResponse
    {
        $cuenta->update($request->validated());

        Inertia::flash('success', 'Cuenta actualizada correctamente.');

        return to_route('cuentas.index');
    }

    public function destroy(Cuenta $cuenta): RedirectResponse
    {
        if ($cuenta->hijas()->exists()) {
            Inertia::flash('error', 'No se puede eliminar: la cuenta tiene subcuentas.');

            return back();
        }

        $cuenta->delete();

        Inertia::flash('success', 'Cuenta eliminada.');

        return back();
    }

    /**
     * Cuentas que pueden ser padre (las que no son de movimiento).
     */
    private function cuentasPadre(?Cuenta $excepto = null)
    {
        return Cuenta::query()
            ->where('es_de_movimiento', false)
            ->when($excepto, fn ($q) => $q->whereKeyNot($excepto->id))
            ->orderBy('codigo')
            ->get(['id', 'codigo', 'nombre']);
    }
}
