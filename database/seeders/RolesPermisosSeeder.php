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
        'comprobantes_escaneados' => ['ver', 'ver_historial', 'subir', 'reemplazar'],
        'auditoria' => ['ver', 'exportar'],
        'comprobantes' => ['ver', 'crear', 'copiar', 'editar', 'anular', 'imprimir'],
        'cotizaciones' => ['ver', 'crear', 'editar'],
        'depreciacion_activos' => ['ver', 'calcular', 'generar_comprobante'],
        'documentos_identidad' => ['ver', 'subir', 'reemplazar', 'descargar'],
        'documentos_generales' => ['ver', 'ver_todos', 'subir', 'editar', 'eliminar', 'descargar'],
        'personal' => ['ver', 'crear', 'editar', 'desactivar'],
        'entidades' => ['ver', 'crear', 'editar', 'desactivar'],
        'gestiones' => ['ver', 'cerrar', 'reabrir'],
        'plan_cuentas' => ['ver', 'crear', 'editar', 'desactivar', 'eliminar', 'exportar'],
        'reportes' => ['libro_diario', 'libro_mayor', 'balance_comprobacion', 'balance_general', 'estado_resultados', 'evolucion_patrimonio', 'flujo_efectivo', 'archivo_siat', 'exportar'],
        'usuarios' => ['ver', 'crear', 'editar', 'desactivar', 'asignar_roles', 'restablecer_password'],
    ];

    // Módulos de administración que el CONTADOR no maneja (el módulo Roles no tiene permisos: es solo del SUPER ADMINISTRADOR)
    private const MODULOS_SOLO_ADMINISTRADOR = ['auditoria', 'personal', 'usuarios'];

    // Permisos sueltos que el CONTADOR tampoco tiene
    private const PERMISOS_SOLO_ADMINISTRADOR = ['plan_cuentas.eliminar', 'documentos_generales.ver_todos'];

    public function run(): void
    {
        // Limpia la caché de Spatie antes de crear permisos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // Crea cada permiso si todavía no existe
        $cf3j_nombres = [];
        $cf3j_nuevos = [];
        foreach (self::PERMISOS as $cf3j_modulo => $cf3j_acciones) {
            foreach ($cf3j_acciones as $cf3j_accion) {
                $cf3j_nombres[] = "{$cf3j_modulo}.{$cf3j_accion}";
                $cf3j_permiso = Permission::firstOrCreate(['name' => "{$cf3j_modulo}.{$cf3j_accion}"]);

                if ($cf3j_permiso->wasRecentlyCreated) {
                    $cf3j_nuevos[] = $cf3j_permiso->name;
                }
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

        $cf3j_contador = Role::firstOrCreate(['name' => Usuario::ROL_CONTADOR]);

        // Si el rol ya existía, solo recibe los permisos nuevos: se respeta lo que el SUPER ADMINISTRADOR cambió en Roles
        $cf3j_contador->givePermissionTo($cf3j_contador->wasRecentlyCreated
            ? $cf3j_permisosContador
            : $cf3j_permisosContador->whereIn('name', $cf3j_nuevos));
    }
}
