<?php

namespace App\Http\Controllers;

use App\Http\Requests\RestablecerPasswordRequest;
use App\Http\Requests\StoreUsuarioRequest;
use App\Http\Requests\UpdateUsuarioRequest;
use App\Models\Empleado;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

// Cuentas de acceso de los empleados registrados (no se eliminan: se desactivan)
class UsuarioController extends Controller implements HasMiddleware
{
    // Error al elegir un rol que da más permisos de los que tiene quien lo asigna
    private const ROL_NO_PERMITIDO = 'No puede asignar un rol con permisos que usted no tiene.';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:usuarios.ver', only: ['index']),
            new Middleware('permission:usuarios.crear', only: ['create', 'store']),
            new Middleware('permission:usuarios.editar', only: ['edit', 'update']),
            new Middleware('permission:usuarios.desactivar', only: ['cambiarEstado']),
            new Middleware('permission:usuarios.restablecer_password', only: ['restablecerPassword']),
        ];
    }

    // Listado con búsqueda por correo, CI o nombre del empleado, filtro por estado y paginación
    public function index(Request $request): Response
    {
        $buscar = $request->string('buscar')->trim()->value();
        $estado = $request->string('estado')->value();
        $actual = $request->user();

        $usuarios = Usuario::query()
            ->with(['empleado', 'roles.permissions', 'permissions'])
            ->when($buscar, fn ($query) => $query->where(fn ($q) => $q
                ->where('email', 'like', "%{$buscar}%")
                ->orWhereHas('empleado', fn ($e) => $e
                    ->where('ci', 'like', "%{$buscar}%")
                    ->orWhere('nombres', 'like', "%{$buscar}%")
                    ->orWhere('apellidos', 'like', "%{$buscar}%"))))
            ->when($estado === 'activos', fn ($query) => $query->where('estado', true))
            ->when($estado === 'inactivos', fn ($query) => $query->where('estado', false))
            ->orderBy('email')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Usuario $usuario) => [
                'id' => $usuario->id,
                'email' => $usuario->email,
                'estado' => $usuario->estado,
                'rol' => $usuario->roles->first()?->name,
                // false: tiene más permisos que el usuario actual, así que no lo puede modificar
                'administrable' => $actual->puedeAdministrar($usuario),
                'empleado' => [
                    'ci' => $usuario->empleado->ci,
                    'nombre' => $usuario->empleado->nombre_completo,
                    'cargo' => $usuario->empleado->cargo,
                    'estado' => $usuario->empleado->estado,
                ],
            ]);

        return Inertia::render('usuarios/Index', [
            'usuarios' => $usuarios,
            'filtros' => ['buscar' => $buscar, 'estado' => $estado],
        ]);
    }

    // Formulario: solo empleados activos que todavía no tienen usuario (?empleado= lo preselecciona)
    public function create(Request $request): Response
    {
        $empleados = Empleado::query()
            ->where('estado', true)
            ->whereDoesntHave('usuario')
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->get()
            ->map(fn (Empleado $empleado) => [
                'id' => $empleado->id,
                'ci' => $empleado->ci,
                'nombre' => $empleado->nombre_completo,
                'cargo' => $empleado->cargo,
            ]);

        $preseleccionado = $request->integer('empleado');

        return Inertia::render('usuarios/Create', [
            'empleados' => $empleados,
            'roles' => $this->rolesAsignables($request->user()),
            'empleadoId' => $empleados->contains('id', $preseleccionado) ? $preseleccionado : null,
        ]);
    }

    public function store(StoreUsuarioRequest $request): RedirectResponse
    {
        if ($request->validated('rol') === Usuario::ROL_SUPER_ADMINISTRADOR) {
            return back()->withErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
        }

        if (! $request->user()->puedeAsignarRol(Role::findByName($request->validated('rol')))) {
            return back()->withErrors(['rol' => self::ROL_NO_PERMITIDO]);
        }

        $usuario = DB::transaction(function () use ($request) {
            $usuario = Usuario::create([
                'empleado_id' => $request->validated('empleado_id'),
                'email' => $request->validated('email'),
                'password_hash' => $request->validated('password'), // el cast "hashed" la cifra
                'estado' => true,
            ]);

            // Un solo rol por usuario
            $usuario->syncRoles([$request->validated('rol')]);

            return $usuario;
        });

        Inertia::flash('success', "Usuario {$usuario->email} creado correctamente.");

        return to_route('usuarios.index');
    }

    public function edit(Request $request, Usuario $usuario): Response|RedirectResponse
    {
        if (! $request->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        $usuario->load('empleado', 'roles:id,name');

        return Inertia::render('usuarios/Edit', [
            'usuario' => [
                'id' => $usuario->id,
                'email' => $usuario->email,
                'estado' => $usuario->estado,
                'rol' => $usuario->roles->first()?->name,
                'empleado' => [
                    'ci' => $usuario->empleado->ci,
                    'nombre' => $usuario->empleado->nombre_completo,
                    'cargo' => $usuario->empleado->cargo,
                ],
            ],
            'roles' => $this->rolesAsignables($request->user()),
            // El rol solo se cambia con permiso y nunca el propio
            'puedeCambiarRol' => $request->user()->can('usuarios.asignar_roles') && ! $request->user()->is($usuario),
        ]);
    }

    public function update(UpdateUsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        if (! $request->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        $rolNuevo = $request->validated('rol');
        $rolActual = $usuario->roles()->value('name');
        $cambiaRol = $rolNuevo && $rolNuevo !== $rolActual && $request->user()->can('usuarios.asignar_roles');

        if ($cambiaRol && $request->user()->is($usuario)) {
            return back()->withErrors(['rol' => 'No puede cambiar su propio rol.']);
        }

        if ($cambiaRol && $usuario->esUltimoSuperAdministrador()) {
            return back()->withErrors(['rol' => 'Es el único SUPER ADMINISTRADOR activo: no se le puede quitar el rol.']);
        }

        if ($cambiaRol && $rolNuevo === Usuario::ROL_SUPER_ADMINISTRADOR) {
            return back()->withErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
        }

        if ($cambiaRol && ! $request->user()->puedeAsignarRol(Role::findByName($rolNuevo))) {
            return back()->withErrors(['rol' => self::ROL_NO_PERMITIDO]);
        }

        DB::transaction(function () use ($request, $usuario, $cambiaRol, $rolNuevo) {
            $usuario->update(['email' => $request->validated('email')]);

            if ($cambiaRol) {
                $usuario->syncRoles([$rolNuevo]);
            }
        });

        Inertia::flash('success', "Usuario {$usuario->email} actualizado correctamente.");

        return to_route('usuarios.index');
    }

    // Activa o desactiva la cuenta (un usuario inactivo no puede iniciar sesión)
    public function cambiarEstado(Request $request, Usuario $usuario): RedirectResponse
    {
        if ($usuario->estado && $request->user()->is($usuario)) {
            Inertia::flash('error', 'No puede desactivar su propio usuario.');

            return back();
        }

        if (! $request->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        if ($usuario->estado && $usuario->esUltimoSuperAdministrador()) {
            Inertia::flash('error', 'No se puede desactivar: es el único SUPER ADMINISTRADOR activo del sistema.');

            return back();
        }

        $usuario->update(['estado' => ! $usuario->estado]);

        // Aviso si se activa la cuenta pero el empleado sigue inactivo
        $aviso = $usuario->estado && ! $usuario->empleado->estado
            ? ' Su empleado está desactivado, así que todavía no podrá iniciar sesión.'
            : '';

        Inertia::flash('success', ($usuario->estado ? "Usuario {$usuario->email} activado." : "Usuario {$usuario->email} desactivado.").$aviso);

        return back();
    }

    // Asigna una nueva contraseña escrita por el administrador
    public function restablecerPassword(RestablecerPasswordRequest $request, Usuario $usuario): RedirectResponse
    {
        if (! $request->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        $usuario->update(['password_hash' => $request->validated('password')]);

        // Cierra las sesiones abiertas de ese usuario: quien conocía la contraseña anterior queda fuera
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $usuario->id)
                ->where('id', '!=', $request->session()->getId())
                ->delete();
        }

        Inertia::flash('success', "Contraseña de {$usuario->email} restablecida.");

        return back();
    }

    // Roles que el usuario actual puede asignar (nunca SUPER ADMINISTRADOR ni uno con permisos que él no tiene)
    private function rolesAsignables(Usuario $actual): Collection
    {
        return Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $rol) => $actual->puedeAsignarRol($rol))
            ->pluck('name')
            ->values();
    }

    // Respuesta cuando se intenta modificar a un usuario con más permisos que el actual
    private function sinPermisoSobre(): RedirectResponse
    {
        Inertia::flash('error', 'No puede modificar a un usuario con más permisos que usted.');

        return to_route('usuarios.index');
    }
}
