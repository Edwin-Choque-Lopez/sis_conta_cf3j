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
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_buscar = $cf3j_peticion->string('buscar')->trim()->value();
        $cf3j_estado = $cf3j_peticion->string('estado')->value();

        $cf3j_empleados = Empleado::query()
            ->withExists('usuario as tiene_usuario')
            ->when($cf3j_buscar, fn ($cf3j_consulta) => $cf3j_consulta->where(fn ($cf3j_subconsulta) => $cf3j_subconsulta
                ->where('ci', 'like', "%{$cf3j_buscar}%")
                ->orWhere('nombres', 'like', "%{$cf3j_buscar}%")
                ->orWhere('apellidos', 'like', "%{$cf3j_buscar}%")
                ->orWhere('cargo', 'like', "%{$cf3j_buscar}%")))
            ->when($cf3j_estado === 'activos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->when($cf3j_estado === 'inactivos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', false))
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->paginate(15)
            ->withQueryString();

        return Inertia::render('empleados/Index', [
            'empleados' => $cf3j_empleados,
            'filtros' => ['buscar' => $cf3j_buscar, 'estado' => $cf3j_estado],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('empleados/Create');
    }

    public function store(StoreEmpleadoRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_empleadoNuevo = Empleado::create($cf3j_peticion->validated());

        Inertia::flash('success', "Empleado {$cf3j_empleadoNuevo->nombre_completo} registrado correctamente.");

        return to_route('empleados.index');
    }

    public function edit(Empleado $empleado): Response
    {
        return Inertia::render('empleados/Edit', [
            'empleado' => $empleado->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
        ]);
    }

    public function update(UpdateEmpleadoRequest $cf3j_peticion, Empleado $empleado): RedirectResponse
    {
        $empleado->update($cf3j_peticion->validated());

        Inertia::flash('success', "Empleado {$empleado->nombre_completo} actualizado correctamente.");

        return to_route('empleados.index');
    }

    // Activa o desactiva al empleado; si está inactivo, su usuario no puede iniciar sesión
    public function cambiarEstado(Request $cf3j_peticion, Empleado $empleado): RedirectResponse
    {
        // Nadie puede desactivarse a sí mismo y quedarse fuera del sistema
        if ($empleado->estado && $cf3j_peticion->user()->empleado_id === $empleado->id) {
            Inertia::flash('error', 'No puede desactivar su propio registro de empleado.');

            return back();
        }

        // Nadie bloquea ni devuelve el acceso a un usuario con más permisos que él
        if ($empleado->usuario && ! $cf3j_peticion->user()->puedeAdministrar($empleado->usuario)) {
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
