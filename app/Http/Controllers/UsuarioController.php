<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\CambiaEstado;
use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\RestablecerPasswordRequest;
use App\Http\Requests\StoreUsuarioRequest;
use App\Http\Requests\UpdateUsuarioRequest;
use App\Models\Personal;
use App\Models\Usuario;
use App\Support\Auditoria;
use App\Support\Busqueda;
use App\Support\EtiquetasPermisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

// Cuentas de acceso de los personal registrados (no se eliminan: se desactivan)
class UsuarioController extends Controller implements HasMiddleware
{
    use CambiaEstado, PaginaListados;

    // Error al elegir un rol que da más permisos de los que tiene quien lo asigna
    private const ROL_NO_PERMITIDO = 'No puede asignar un rol con permisos que usted no tiene.';

    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:usuarios.ver', only: ['index', 'show']),
            new Middleware('permission:usuarios.crear', only: ['create', 'store']),
            new Middleware('permission:usuarios.editar', only: ['edit', 'update']),
            new Middleware('permission:usuarios.desactivar', only: ['cambiarEstado']),
            new Middleware('permission:usuarios.restablecer_password', only: ['restablecerPassword']),
        ];
    }

    // Listado con búsqueda por correo, CI o nombre del personal, filtro por estado y paginación
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_buscar = $this->textoFiltro($cf3j_peticion, 'buscar');
        $cf3j_estado = $this->textoFiltro($cf3j_peticion, 'estado');
        $cf3j_usuarioActual = $cf3j_peticion->user();

        $cf3j_usuarios = Usuario::query()
            ->with(['personal', 'roles.permissions', 'permissions'])
            ->when($cf3j_buscar, fn ($cf3j_consulta) => $cf3j_consulta->where(fn ($cf3j_subconsulta) => $cf3j_subconsulta
                ->whereRaw(Busqueda::condicion('email'), [Busqueda::patron($cf3j_buscar)])
                ->orWhereHas('personal', fn ($cf3j_consultaPersonal) => Busqueda::enColumnas($cf3j_consultaPersonal, ['ci', 'nombres', 'apellidos'], $cf3j_buscar))))
            ->when($cf3j_estado === 'activos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', true))
            ->when($cf3j_estado === 'inactivos', fn ($cf3j_consulta) => $cf3j_consulta->where('estado', false))
            ->orderBy('email')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(fn (Usuario $cf3j_usuarioFila) => [
                'id' => $cf3j_usuarioFila->id,
                'email' => $cf3j_usuarioFila->email,
                'estado' => $cf3j_usuarioFila->estado,
                'rol' => $cf3j_usuarioFila->roles->first()?->name,
                // false: tiene más permisos que el usuario actual, así que no lo puede modificar
                'administrable' => $cf3j_usuarioActual->puedeAdministrar($cf3j_usuarioFila),
                // true: es la cuenta del súper administrador y no se desactiva
                'protegido' => $cf3j_usuarioFila->esSuperAdministrador(),
                'personal' => [
                    'ci' => $cf3j_usuarioFila->personal->ci,
                    'nombre' => $cf3j_usuarioFila->personal->nombre_completo,
                    'cargo' => $cf3j_usuarioFila->personal->cargo,
                    'estado' => $cf3j_usuarioFila->personal->estado,
                ],
            ]);

        return Inertia::render('usuarios/Index', [
            'usuarios' => $cf3j_usuarios,
            'filtros' => ['buscar' => $cf3j_buscar, 'estado' => $cf3j_estado, 'por_pagina' => $this->porPaginaElegido($cf3j_peticion)],
        ]);
    }

    // Formulario: solo personal activos que todavía no tienen usuario (?personal= lo preselecciona)
    public function create(Request $cf3j_peticion): Response
    {
        $cf3j_listaPersonal = Personal::query()
            ->where('estado', true)
            ->whereDoesntHave('usuario')
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->get()
            ->map(fn (Personal $cf3j_personal) => [
                'id' => $cf3j_personal->id,
                'ci' => $cf3j_personal->ci,
                'nombre' => $cf3j_personal->nombre_completo,
                'cargo' => $cf3j_personal->cargo,
            ]);

        $cf3j_preseleccionado = $cf3j_peticion->integer('personal');

        return Inertia::render('usuarios/Create', [
            'personal' => $cf3j_listaPersonal,
            'roles' => $this->rolesAsignables($cf3j_peticion->user()),
            'personalId' => $cf3j_listaPersonal->contains('id', $cf3j_preseleccionado) ? $cf3j_preseleccionado : null,
        ]);
    }

    public function store(StoreUsuarioRequest $cf3j_peticion): RedirectResponse
    {
        if ($cf3j_peticion->validated('rol') === Usuario::ROL_SUPER_ADMINISTRADOR) {
            return back()->withErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
        }

        if (! $cf3j_peticion->user()->puedeAsignarRol(Role::findByName($cf3j_peticion->validated('rol')))) {
            return back()->withErrors(['rol' => self::ROL_NO_PERMITIDO]);
        }

        $cf3j_usuarioNuevo = Auditoria::crear(function () use ($cf3j_peticion) {
            $cf3j_usuarioNuevo = Usuario::create([
                'personal_id' => $cf3j_peticion->validated('personal_id'),
                'email' => $cf3j_peticion->validated('email'),
                'password_hash' => $cf3j_peticion->validated('password'), // el cast "hashed" la cifra
                'estado' => true,
            ]);

            // Un solo rol por usuario
            $cf3j_usuarioNuevo->syncRoles([$cf3j_peticion->validated('rol')]);

            return $cf3j_usuarioNuevo;
        });

        Inertia::flash('success', "Usuario {$cf3j_usuarioNuevo->email} creado correctamente.");

        return to_route('usuarios.index');
    }

    // Ficha de solo lectura: cuenta, personal, rol y permisos que recibe por ese rol
    public function show(Request $cf3j_peticion, Usuario $usuario): Response
    {
        $usuario->load('personal', 'roles:id,name');
        $cf3j_esSuperAdministrador = $usuario->esSuperAdministrador();

        return Inertia::render('usuarios/Show', [
            'usuario' => [
                'id' => $usuario->id,
                'email' => $usuario->email,
                'estado' => $usuario->estado,
                'rol' => $usuario->roles->first()?->name,
                'esSuperAdministrador' => $cf3j_esSuperAdministrador,
                // El súper administrador tiene acceso total (Gate::before): no se listan sus permisos
                'permisos' => $cf3j_esSuperAdministrador ? [] : $usuario->getAllPermissions()->pluck('name')->sort()->values(),
                'modulos' => $cf3j_esSuperAdministrador ? [] : EtiquetasPermisos::agrupar($usuario->getAllPermissions()->pluck('name')),
                'personal' => [
                    'id' => $usuario->personal->id,
                    'ci' => $usuario->personal->ci,
                    'nombre' => $usuario->personal->nombre_completo,
                    'cargo' => $usuario->personal->cargo,
                    'estado' => $usuario->personal->estado,
                ],
            ],
            'administrable' => $cf3j_peticion->user()->puedeAdministrar($usuario),
            'protegido' => $cf3j_esSuperAdministrador,
        ]);
    }

    public function edit(Request $cf3j_peticion, Usuario $usuario): Response|RedirectResponse
    {
        if (! $cf3j_peticion->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        $usuario->load('personal', 'roles:id,name');

        return Inertia::render('usuarios/Edit', [
            'usuario' => [
                'id' => $usuario->id,
                'email' => $usuario->email,
                'estado' => $usuario->estado,
                'rol' => $usuario->roles->first()?->name,
                'personal' => [
                    'ci' => $usuario->personal->ci,
                    'nombre' => $usuario->personal->nombre_completo,
                    'cargo' => $usuario->personal->cargo,
                ],
            ],
            'roles' => $this->rolesAsignables($cf3j_peticion->user()),
            // El rol solo se cambia con permiso y nunca el propio
            'puedeCambiarRol' => $cf3j_peticion->user()->can('usuarios.asignar_roles') && ! $cf3j_peticion->user()->is($usuario),
        ]);
    }

    public function update(UpdateUsuarioRequest $cf3j_peticion, Usuario $usuario): RedirectResponse
    {
        if (! $cf3j_peticion->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        $cf3j_rolNuevo = $cf3j_peticion->validated('rol');
        $cf3j_rolActual = $usuario->roles()->value('name');
        $cf3j_cambiaRol = $cf3j_rolNuevo && $cf3j_rolNuevo !== $cf3j_rolActual && $cf3j_peticion->user()->can('usuarios.asignar_roles');

        if ($cf3j_cambiaRol && $cf3j_peticion->user()->is($usuario)) {
            return back()->withErrors(['rol' => 'No puede cambiar su propio rol.']);
        }

        if ($cf3j_cambiaRol && $usuario->esUltimoSuperAdministrador()) {
            return back()->withErrors(['rol' => 'Es el único SUPER ADMINISTRADOR activo: no se le puede quitar el rol.']);
        }

        if ($cf3j_cambiaRol && $cf3j_rolNuevo === Usuario::ROL_SUPER_ADMINISTRADOR) {
            return back()->withErrors(['rol' => Usuario::ERROR_ROL_UNICO]);
        }

        if ($cf3j_cambiaRol && ! $cf3j_peticion->user()->puedeAsignarRol(Role::findByName($cf3j_rolNuevo))) {
            return back()->withErrors(['rol' => self::ROL_NO_PERMITIDO]);
        }

        Auditoria::editar($usuario, function () use ($cf3j_peticion, $usuario, $cf3j_cambiaRol, $cf3j_rolNuevo) {
            $usuario->update(['email' => $cf3j_peticion->validated('email')]);

            if ($cf3j_cambiaRol) {
                $usuario->syncRoles([$cf3j_rolNuevo]);
            }
        });

        Inertia::flash('success', "Usuario {$usuario->email} actualizado correctamente.");

        return to_route('usuarios.index');
    }

    // Activa o desactiva la cuenta (un usuario inactivo no puede iniciar sesión)
    public function cambiarEstado(Request $cf3j_peticion, Usuario $usuario): RedirectResponse
    {
        if ($this->yaTieneEstado($cf3j_peticion, $usuario)) {
            return back();
        }

        // La cuenta del súper administrador nunca se desactiva
        if ($usuario->estado && $usuario->esSuperAdministrador()) {
            Inertia::flash('error', Usuario::ERROR_SUPER_ADMINISTRADOR_PROTEGIDO);

            return back();
        }

        if ($usuario->estado && $cf3j_peticion->user()->is($usuario)) {
            Inertia::flash('error', 'No puede desactivar su propio usuario.');

            return back();
        }

        if (! $cf3j_peticion->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        Auditoria::editar($usuario, fn () => $usuario->update(['estado' => ! $usuario->estado]), $usuario->estado ? 'DESACTIVAR' : 'ACTIVAR');

        // Aviso si se activa la cuenta pero el personal sigue inactivo
        $cf3j_aviso = $usuario->estado && ! $usuario->personal->estado
            ? ' Su personal está desactivado, así que todavía no podrá iniciar sesión.'
            : '';

        Inertia::flash('success', ($usuario->estado ? "Usuario {$usuario->email} activado." : "Usuario {$usuario->email} desactivado.").$cf3j_aviso);

        return back();
    }

    // Asigna una nueva contraseña escrita por el administrador
    public function restablecerPassword(RestablecerPasswordRequest $cf3j_peticion, Usuario $usuario): RedirectResponse
    {
        if (! $cf3j_peticion->user()->puedeAdministrar($usuario)) {
            return $this->sinPermisoSobre();
        }

        DB::transaction(function () use ($cf3j_peticion, $usuario) {
            $usuario->update(['password_hash' => $cf3j_peticion->validated('password')]);
            // Solo se anota que se cambió, nunca su valor
            Auditoria::registrar('RESTABLECER', $usuario, [], ['password' => 'RESTABLECIDA']);
        });

        // Cierra las sesiones abiertas de ese usuario: quien conocía la contraseña anterior queda fuera
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $usuario->id)
                ->where('id', '!=', $cf3j_peticion->session()->getId())
                ->delete();
        }

        Inertia::flash('success', "Contraseña de {$usuario->email} restablecida.");

        return back();
    }

    // Roles que el usuario actual puede asignar (nunca SUPER ADMINISTRADOR ni uno con permisos que él no tiene)
    private function rolesAsignables(Usuario $cf3j_usuarioActual): Collection
    {
        return Role::query()
            ->with('permissions')
            ->orderBy('name')
            ->get()
            ->filter(fn (Role $cf3j_rol) => $cf3j_usuarioActual->puedeAsignarRol($cf3j_rol))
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
