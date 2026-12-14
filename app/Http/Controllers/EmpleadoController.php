<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmpleadoRequest;
use App\Http\Requests\UpdateEmpleadoRequest;
use App\Models\Empleado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Inertia\Inertia;
use Inertia\Response;

// Registro del personal del Campo Ferial (no se eliminan: se desactivan)
class EmpleadoController extends Controller implements HasMiddleware
{
    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:empleados.ver', only: ['index']),
            new Middleware('permission:empleados.crear', only: ['create', 'store']),
            new Middleware('permission:empleados.editar', only: ['edit', 'update']),
            new Middleware('permission:empleados.desactivar', only: ['cambiarEstado']),
        ];
    }

    // Listado con búsqueda, filtro por estado y paginación
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->value();
        $estado = $request->string('estado')->value();

        $empleados = Empleado::query()
            ->withExists('usuario as tiene_usuario')
            ->when($buscar, fn ($query) => $query->where(fn ($q) => $q
                ->where('ci', 'like', "%{$buscar}%")
                ->orWhere('nombres', 'like', "%{$buscar}%")
                ->orWhere('apellidos', 'like', "%{$buscar}%")
                ->orWhere('cargo', 'like', "%{$buscar}%")))
            ->when($estado === 'activos', fn ($query) => $query->where('estado', true))
            ->when($estado === 'inactivos', fn ($query) => $query->where('estado', false))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('empleados/Index', [
            'empleados' => $empleados,
            'filtros' => ['buscar' => $buscar, 'estado' => $estado],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('empleados/Create');
    }

    public function store(StoreEmpleadoRequest $request): RedirectResponse
    {
        $empleado = Empleado::create($request->validated());

        Inertia::flash('success', "Empleado {$empleado->nombre_completo} registrado correctamente.");

        return to_route('empleados.index');
    }

    public function edit(Empleado $empleado): Response
    {
        return Inertia::render('empleados/Edit', [
            'empleado' => $empleado->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
        ]);
    }

    public function update(UpdateEmpleadoRequest $request, Empleado $empleado): RedirectResponse
    {
        $empleado->update($request->validated());

        Inertia::flash('success', "Empleado {$empleado->nombre_completo} actualizado correctamente.");

        return to_route('empleados.index');
    }

    // Activa o desactiva al empleado; si está inactivo, su usuario no puede iniciar sesión
    public function cambiarEstado(Request $request, Empleado $empleado): RedirectResponse
    {
        // Nadie puede desactivarse a sí mismo y quedarse fuera del sistema
        if ($empleado->estado && $request->user()->empleado_id === $empleado->id) {
            Inertia::flash('error', 'No puede desactivar su propio registro de empleado.');

            return back();
        }

        // Nadie bloquea ni devuelve el acceso a un usuario con más permisos que él
        if ($empleado->usuario && ! $request->user()->puedeAdministrar($empleado->usuario)) {
            Inertia::flash('error', 'No puede cambiar el estado de este empleado: su usuario tiene más permisos que usted.');

            return back();
        }

        // El sistema siempre debe tener un súper administrador que pueda entrar
        if ($empleado->estado && $empleado->usuario?->esUltimoSuperAdministrador()) {
            Inertia::flash('error', 'No se puede desactivar: es el único SUPER ADMINISTRADOR activo del sistema.');

            return back();
        }

        $empleado->update(['estado' => ! $empleado->estado]);

        Inertia::flash('success', $empleado->estado
            ? "Empleado {$empleado->nombre_completo} activado."
            : "Empleado {$empleado->nombre_completo} desactivado; su usuario ya no podrá iniciar sesión.");

        return back();
    }
}
