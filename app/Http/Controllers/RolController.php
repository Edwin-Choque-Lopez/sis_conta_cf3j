<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreRolRequest;
use App\Http\Requests\UpdateRolRequest;
use App\Models\Usuario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// Roles y sus permisos (Spatie); el SUPER ADMINISTRADOR está protegido
class RolController extends Controller implements HasMiddleware
{
    // Permisos de Spatie requeridos por cada acción
    public static function middleware(): array
    {
        return [
            new Middleware('permission:roles.ver', only: ['index']),
            new Middleware('permission:roles.crear', only: ['create', 'store']),
            new Middleware('permission:roles.editar', only: ['edit', 'update']),
            new Middleware('permission:roles.eliminar', only: ['destroy']),
        ];
    }

    // Listado con la cantidad de permisos y de usuarios de cada rol
    public function index(): Response
    {
        $cf3j_roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->get()
            ->map(fn (Role $cf3j_rolListado) => [
                'id' => $cf3j_rolListado->id,
                'nombre' => $cf3j_rolListado->name,
                'permisos' => $cf3j_rolListado->name === Usuario::ROL_SUPER_ADMINISTRADOR ? Permission::count() : $cf3j_rolListado->permissions_count,
                'usuarios' => $cf3j_rolListado->users_count,
                'protegido' => $cf3j_rolListado->name === Usuario::ROL_SUPER_ADMINISTRADOR,
            ]);

        return Inertia::render('roles/Index', [
            'roles' => $cf3j_roles,
            'totalPermisos' => Permission::count(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('roles/Create', [
            'modulos' => $this->permisosPorModulo(),
        ]);
    }

    public function store(StoreRolRequest $cf3j_peticion): RedirectResponse
    {
        $cf3j_rolNuevo = DB::transaction(function () use ($cf3j_peticion) {
            $cf3j_rolNuevo = Role::create(['name' => $cf3j_peticion->validated('name'), 'guard_name' => 'web']);
            $cf3j_rolNuevo->syncPermissions($cf3j_peticion->validated('permisos'));

            return $cf3j_rolNuevo;
        });

        Inertia::flash('success', "Rol {$cf3j_rolNuevo->name} creado correctamente.");

        return to_route('roles.index');
    }

    public function edit(Role $rol): Response|RedirectResponse
    {
        if ($this->esProtegido($rol)) {
            return $this->rechazarProtegido();
        }

        return Inertia::render('roles/Edit', [
            'rol' => [
                'id' => $rol->id,
                'name' => $rol->name,
                'permisos' => $rol->permissions()->pluck('name'),
                'usuarios' => $rol->users()->count(),
            ],
            'modulos' => $this->permisosPorModulo(),
        ]);
    }

    public function update(UpdateRolRequest $cf3j_peticion, Role $rol): RedirectResponse
    {
        if ($this->esProtegido($rol)) {
            return $this->rechazarProtegido();
        }

        DB::transaction(function () use ($cf3j_peticion, $rol) {
            $rol->update(['name' => $cf3j_peticion->validated('name')]);
            $rol->syncPermissions($cf3j_peticion->validated('permisos'));
        });

        Inertia::flash('success', "Rol {$rol->name} actualizado correctamente.");

        return to_route('roles.index');
    }

    // Solo se elimina si ningún usuario lo tiene asignado
    public function destroy(Role $rol): RedirectResponse
    {
        if ($this->esProtegido($rol)) {
            return $this->rechazarProtegido();
        }

        if ($rol->users()->exists()) {
            Inertia::flash('error', "No se puede eliminar el rol {$rol->name}: tiene usuarios asignados.");

            return back();
        }

        $rol->delete();

        Inertia::flash('success', "Rol {$rol->name} eliminado.");

        return to_route('roles.index');
    }

    // Permisos agrupados por módulo (la parte del nombre antes del punto)
    private function permisosPorModulo(): array
    {
        return Permission::query()
            ->orderBy('name')
            ->pluck('name')
            ->groupBy(fn (string $cf3j_permiso) => str($cf3j_permiso)->before('.')->value())
            ->map(fn ($cf3j_permisos, string $cf3j_modulo) => [
                'modulo' => $cf3j_modulo,
                'titulo' => str($cf3j_modulo)->replace('_', ' ')->ucfirst()->value(),
                'permisos' => $cf3j_permisos->map(fn (string $cf3j_permiso) => [
                    'nombre' => $cf3j_permiso,
                    'accion' => str($cf3j_permiso)->after('.')->replace('_', ' ')->ucfirst()->value(),
                ])->values(),
            ])
            ->values()
            ->all();
    }

    // El SUPER ADMINISTRADOR siempre tiene acceso total (Gate::before)
    private function esProtegido(Role $cf3j_rolRevisado): bool
    {
        return $cf3j_rolRevisado->name === Usuario::ROL_SUPER_ADMINISTRADOR;
    }

    private function rechazarProtegido(): RedirectResponse
    {
        Inertia::flash('error', 'El rol SUPER ADMINISTRADOR no se puede modificar ni eliminar: siempre tiene acceso total.');

        return to_route('roles.index');
    }
}
