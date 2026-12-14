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
        $roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->get()
            ->map(fn (Role $rol) => [
                'id' => $rol->id,
                'nombre' => $rol->name,
                'permisos' => $rol->name === Usuario::ROL_SUPER_ADMINISTRADOR ? Permission::count() : $rol->permissions_count,
                'usuarios' => $rol->users_count,
                'protegido' => $rol->name === Usuario::ROL_SUPER_ADMINISTRADOR,
            ]);

        return Inertia::render('roles/Index', [
            'roles' => $roles,
            'totalPermisos' => Permission::count(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('roles/Create', [
            'modulos' => $this->permisosPorModulo(),
        ]);
    }

    public function store(StoreRolRequest $request): RedirectResponse
    {
        $rol = DB::transaction(function () use ($request) {
            $rol = Role::create(['name' => $request->validated('name'), 'guard_name' => 'web']);
            $rol->syncPermissions($request->validated('permisos'));

            return $rol;
        });

        Inertia::flash('success', "Rol {$rol->name} creado correctamente.");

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

    public function update(UpdateRolRequest $request, Role $rol): RedirectResponse
    {
        if ($this->esProtegido($rol)) {
            return $this->rechazarProtegido();
        }

        DB::transaction(function () use ($request, $rol) {
            $rol->update(['name' => $request->validated('name')]);
            $rol->syncPermissions($request->validated('permisos'));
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
            ->groupBy(fn (string $permiso) => str($permiso)->before('.')->value())
            ->map(fn ($permisos, string $modulo) => [
                'modulo' => $modulo,
                'titulo' => str($modulo)->replace('_', ' ')->ucfirst()->value(),
                'permisos' => $permisos->map(fn (string $permiso) => [
                    'nombre' => $permiso,
                    'accion' => str($permiso)->after('.')->replace('_', ' ')->ucfirst()->value(),
                ])->values(),
            ])
            ->values()
            ->all();
    }

    // El SUPER ADMINISTRADOR siempre tiene acceso total (Gate::before)
    private function esProtegido(Role $rol): bool
    {
        return $rol->name === Usuario::ROL_SUPER_ADMINISTRADOR;
    }

    private function rechazarProtegido(): RedirectResponse
    {
        Inertia::flash('error', 'El rol SUPER ADMINISTRADOR no se puede modificar ni eliminar: siempre tiene acceso total.');

        return to_route('roles.index');
    }
}
