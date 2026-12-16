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
        'tipos_documento' => ['ver', 'crear', 'editar', 'desactivar'],
        'usuarios' => ['ver', 'crear', 'editar', 'desactivar', 'asignar_roles', 'restablecer_password'],
    ];

    // Módulos de administración que el CONTADOR no maneja (el módulo Roles no tiene permisos: es solo del SUPER ADMINISTRADOR)
    private const MODULOS_SOLO_ADMINISTRADOR = ['auditoria', 'empleados', 'usuarios'];

    // Permisos sueltos que el CONTADOR tampoco tiene
    private const PERMISOS_SOLO_ADMINISTRADOR = ['plan_cuentas.eliminar'];

    public function run(): void
    {
        // Limpia la caché de Spatie antes de crear permisos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Crea cada permiso si todavía no existe
        $cf3j_nombres = [];
        foreach (self::PERMISOS as $cf3j_modulo => $cf3j_acciones) {
            foreach ($cf3j_acciones as $cf3j_accion) {
                $cf3j_nombres[] = "{$cf3j_modulo}.{$cf3j_accion}";
                Permission::firstOrCreate(['name' => "{$cf3j_modulo}.{$cf3j_accion}"]);
            }
        }

        // Borra los permisos que ya no existen en la lista (ej.: renombrados)
        Permission::whereNotIn('name', $cf3j_nombres)->get()->each->delete();

        // El súper administrador recibe todos los permisos
        Role::firstOrCreate(['name' => Usuario::ROL_SUPER_ADMINISTRADOR])
            ->syncPermissions(Permission::all());

        // El contador recibe todo menos la administración del sistema
        $cf3j_permisosContador = Permission::all()
            ->reject(fn (Permission $cf3j_permiso) => in_array(strtok($cf3j_permiso->name, '.'), self::MODULOS_SOLO_ADMINISTRADOR)
                || in_array($cf3j_permiso->name, self::PERMISOS_SOLO_ADMINISTRADOR));

        Role::firstOrCreate(['name' => Usuario::ROL_CONTADOR])
            ->syncPermissions($cf3j_permisosContador);
    }
}
