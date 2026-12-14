<?php

namespace Database\Seeders;

use App\Models\Usuario;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// Crea los permisos de cada módulo y los roles SUPER ADMINISTRADOR y CONTADOR
class RolesPermisosSeeder extends Seeder
{
    // Permisos por módulo: el nombre final es "modulo.accion"
    private const PERMISOS = [
        'activos_fijos' => ['ver', 'crear', 'editar', 'dar_baja'],
        'archivos' => ['ver', 'subir', 'editar', 'eliminar', 'descargar'],
        'auditoria' => ['ver', 'exportar'],
        'comprobantes' => ['ver', 'crear', 'editar', 'eliminar', 'imprimir'],
        'cotizaciones' => ['ver', 'crear', 'editar'],
        'depreciacion_activos' => ['ver', 'calcular', 'generar_comprobante'],
        'documentos_entidad' => ['ver', 'subir', 'editar', 'eliminar', 'descargar'],
        'documentos_generales' => ['ver', 'subir', 'editar', 'eliminar', 'descargar'],
        'empleados' => ['ver', 'crear', 'editar', 'desactivar'],
        'entidades' => ['ver', 'crear', 'editar', 'desactivar'],
        'plan_cuentas' => ['ver', 'crear', 'editar', 'desactivar', 'eliminar', 'exportar'],
        'reportes' => ['libro_diario', 'libro_mayor', 'balance_comprobacion', 'exportar'],
        'roles' => ['ver', 'crear', 'editar', 'eliminar'],
        'tipos_documento' => ['ver', 'crear', 'editar', 'desactivar'],
        'usuarios' => ['ver', 'crear', 'editar', 'desactivar', 'asignar_roles', 'restablecer_password'],
    ];

    // Módulos de administración que el CONTADOR no maneja
    private const MODULOS_SOLO_ADMINISTRADOR = ['auditoria', 'empleados', 'roles', 'usuarios'];

    // Permisos sueltos que el CONTADOR tampoco tiene
    private const PERMISOS_SOLO_ADMINISTRADOR = ['plan_cuentas.eliminar'];

    public function run(): void
    {
        // Limpia la caché de Spatie antes de crear permisos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Crea cada permiso si todavía no existe
        $nombres = [];
        foreach (self::PERMISOS as $modulo => $acciones) {
            foreach ($acciones as $accion) {
                $nombres[] = "{$modulo}.{$accion}";
                Permission::firstOrCreate(['name' => "{$modulo}.{$accion}"]);
            }
        }

        // Borra los permisos que ya no existen en la lista (ej.: renombrados)
        Permission::whereNotIn('name', $nombres)->get()->each->delete();

        // El súper administrador recibe todos los permisos
        Role::firstOrCreate(['name' => Usuario::ROL_SUPER_ADMINISTRADOR])
            ->syncPermissions(Permission::all());

        // El contador recibe todo menos la administración del sistema
        $permisosContador = Permission::all()
            ->reject(fn (Permission $permiso) => in_array(strtok($permiso->name, '.'), self::MODULOS_SOLO_ADMINISTRADOR)
                || in_array($permiso->name, self::PERMISOS_SOLO_ADMINISTRADOR));

        Role::firstOrCreate(['name' => Usuario::ROL_CONTADOR])
            ->syncPermissions($permisosContador);
    }
}
