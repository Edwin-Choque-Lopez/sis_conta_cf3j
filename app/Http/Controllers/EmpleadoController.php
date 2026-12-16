<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreEmpleadoRequest;
use App\Http\Requests\UpdateEmpleadoRequest;
use App\Models\Empleado;
use App\Models\Usuario;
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
            new Middleware('permission:empleados.ver', only: ['index', 'show']),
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

        $cf3j_usuarioActual = $cf3j_peticion->user();

        $cf3j_empleados = Empleado::query()
            ->with(['usuario.roles.permissions', 'usuario.permissions'])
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
            ->withQueryString()
            ->through(fn (Empleado $cf3j_empleadoFila) => [
                ...$cf3j_empleadoFila->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
                'tiene_usuario' => $cf3j_empleadoFila->usuario !== null,
                // false: su usuario tiene más permisos que el usuario actual, así que no lo puede modificar
                'administrable' => $this->puedeModificar($cf3j_usuarioActual, $cf3j_empleadoFila),
                // true: es el empleado del súper administrador y no se desactiva
                'protegido' => (bool) $cf3j_empleadoFila->usuario?->esSuperAdministrador(),
            ]);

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

    // Ficha de solo lectura del empleado y de su usuario, si tiene
    public function show(Request $cf3j_peticion, Empleado $empleado): Response
    {
        $empleado->load('usuario.roles:id,name');

        return Inertia::render('empleados/Show', [
            'empleado' => [
                ...$empleado->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
                'nombre_completo' => $empleado->nombre_completo,
            ],
            'usuario' => $empleado->usuario ? [
                'id' => $empleado->usuario->id,
                'email' => $empleado->usuario->email,
                'estado' => $empleado->usuario->estado,
                'rol' => $empleado->usuario->roles->first()?->name,
            ] : null,
            'administrable' => $this->puedeModificar($cf3j_peticion->user(), $empleado),
            'esPropio' => $cf3j_peticion->user()->empleado_id === $empleado->id,
            'protegido' => (bool) $empleado->usuario?->esSuperAdministrador(),
        ]);
    }

    public function edit(Request $cf3j_peticion, Empleado $empleado): Response|RedirectResponse
    {
        if (! $this->puedeModificar($cf3j_peticion->user(), $empleado)) {
            return $this->sinPermisoSobre();
        }

        return Inertia::render('empleados/Edit', [
            'empleado' => $empleado->only('id', 'ci', 'nombres', 'apellidos', 'cargo', 'estado'),
        ]);
    }

    public function update(UpdateEmpleadoRequest $cf3j_peticion, Empleado $empleado): RedirectResponse
    {
        // Nadie cambia los datos de la persona detrás de un usuario con más permisos que él
        if (! $this->puedeModificar($cf3j_peticion->user(), $empleado)) {
            return $this->sinPermisoSobre();
        }

        $empleado->update($cf3j_peticion->validated());

        Inertia::flash('success', "Empleado {$empleado->nombre_completo} actualizado correctamente.");

        return to_route('empleados.index');
    }

    // Activa o desactiva al empleado; si está inactivo, su usuario no puede iniciar sesión
    public function cambiarEstado(Request $cf3j_peticion, Empleado $empleado): RedirectResponse
    {
        // El empleado del súper administrador nunca se desactiva
        if ($empleado->estado && $empleado->usuario?->esSuperAdministrador()) {
            Inertia::flash('error', Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO);

            return back();
        }

        // Nadie puede desactivarse a sí mismo y quedarse fuera del sistema
        if ($empleado->estado && $cf3j_peticion->user()->empleado_id === $empleado->id) {
            Inertia::flash('error', 'No puede desactivar su propio registro de empleado.');

            return back();
        }

        // Nadie bloquea ni devuelve el acceso a un usuario con más permisos que él
        if (! $this->puedeModificar($cf3j_peticion->user(), $empleado)) {
            Inertia::flash('error', 'No puede cambiar el estado de este empleado: su usuario tiene más permisos que usted.');

            return back();
        }

        $empleado->update(['estado' => ! $empleado->estado]);

        Inertia::flash('success', $empleado->estado
            ? "Empleado {$empleado->nombre_completo} activado."
            : "Empleado {$empleado->nombre_completo} desactivado; su usuario ya no podrá iniciar sesión.");

        return back();
    }

    // ¿Puede editar o cambiar el estado de este empleado? No si su usuario tiene más permisos que quien actúa
    private function puedeModificar(Usuario $cf3j_usuarioActual, Empleado $cf3j_empleado): bool
    {
        return ! $cf3j_empleado->usuario || $cf3j_usuarioActual->puedeAdministrar($cf3j_empleado->usuario);
    }

    // Respuesta cuando se intenta modificar al empleado de un usuario con más permisos que el actual
    private function sinPermisoSobre(): RedirectResponse
    {
        Inertia::flash('error', 'No puede modificar a este empleado: su usuario tiene más permisos que usted.');

        return to_route('empleados.index');
    }
}
