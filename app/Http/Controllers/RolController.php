<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\PaginaListados;
use App\Http\Requests\StoreRolRequest;
use App\Http\Requests\UpdateRolRequest;
use App\Models\Usuario;
use App\Support\Auditoria;
use App\Support\EtiquetasPermisos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

// Roles y sus permisos (Spatie); solo los administra el SUPER ADMINISTRADOR y su propio rol está protegido
class RolController extends Controller implements HasMiddleware
{
    use PaginaListados;

    // Solo el SUPER ADMINISTRADOR administra los roles: no hay permisos roles.* que se puedan otorgar
    public static function middleware(): array
    {
        return [
            new Middleware('role:'.Usuario::ROL_SUPER_ADMINISTRADOR),
        ];
    }

    // Listado con la cantidad de permisos y de usuarios de cada rol
    public function index(Request $cf3j_peticion): Response
    {
        $cf3j_roles = Role::query()
            ->withCount(['permissions', 'users'])
            ->orderBy('name')
            ->paginate($this->porPagina($cf3j_peticion))
            ->withQueryString()
            ->through(fn (Role $cf3j_rolListado) => [
                'id' => $cf3j_rolListado->id,
                'nombre' => $cf3j_rolListado->name,
                'permisos' => $cf3j_rolListado->name === Usuario::ROL_SUPER_ADMINISTRADOR ? Permission::count() : $cf3j_rolListado->permissions_count,
                'usuarios' => $cf3j_rolListado->users_count,
                'protegido' => $cf3j_rolListado->name === Usuario::ROL_SUPER_ADMINISTRADOR,
            ]);

        return Inertia::render('roles/Index', [
            'roles' => $cf3j_roles,
            'totalPermisos' => Permission::count(),
            'filtros' => ['por_pagina' => $this->porPaginaElegido($cf3j_peticion)],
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
        $cf3j_rolNuevo = Auditoria::crear(function () use ($cf3j_peticion) {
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

        Auditoria::editar($rol, function () use ($cf3j_peticion, $rol) {
            $rol->update(['name' => $cf3j_peticion->validated('name')]);
            $rol->syncPermissions($cf3j_peticion->validated('permisos'));
        });

        Inertia::flash('success', "Rol {$rol->name} actualizado correctamente.");

        return to_route('roles.index');
    }

    // Solo se elimina si ningún usuario lo tiene asignado, aunque esté inactivo (integridad referencial)
    public function destroy(Role $rol): RedirectResponse
    {
        if ($this->esProtegido($rol)) {
            return $this->rechazarProtegido();
        }

        // Con el rol bloqueado nadie lo asigna mientras se revisa: borrarlo dejaría a ese usuario sin rol
        $cf3j_eliminado = DB::transaction(function () use ($rol) {
            Role::query()->lockForUpdate()->findOrFail($rol->id);

            if ($rol->users()->exists()) {
                return false;
            }

            $cf3j_fotoAntes = Auditoria::foto($rol);
            $rol->delete();
            Auditoria::registrar('ELIMINAR', $rol, $cf3j_fotoAntes, []);

            return true;
        });

        if (! $cf3j_eliminado) {
            Inertia::flash('error', "No se puede eliminar el rol {$rol->name}: tiene usuarios asignados, aunque estén inactivos.");

            return back();
        }

        Inertia::flash('success', "Rol {$rol->name} eliminado.");

        return to_route('roles.index');
    }

    // Permisos agrupados por módulo (la parte del nombre antes del punto)
    private function permisosPorModulo(): array
    {
        return EtiquetasPermisos::agrupar(Permission::query()->pluck('name'));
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
