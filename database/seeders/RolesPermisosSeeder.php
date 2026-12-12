<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

// [CONFIG] Spatie: crea los permisos por módulo y los roles iniciales (ajustar a los requisitos reales)
class RolesPermisosSeeder extends Seeder
{
    public function run(): void
    {
        // Limpia la caché de permisos antes de crearlos
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $modulos = ['usuarios', 'roles', 'cuentas', 'asientos', 'reportes'];
        $acciones = ['ver', 'crear', 'editar', 'eliminar'];

        foreach ($modulos as $modulo) {
            foreach ($acciones as $accion) {
                Permission::firstOrCreate(['name' => "{$modulo}.{$accion}"]);
            }
        }

        // Permisos especiales del negocio contable
        Permission::firstOrCreate(['name' => 'asientos.aprobar']);
        Permission::firstOrCreate(['name' => 'asientos.anular']);

        // Administrador: todos los permisos (además Gate::before en AppServiceProvider)
        Role::firstOrCreate(['name' => 'Administrador'])
            ->syncPermissions(Permission::all());

        Role::firstOrCreate(['name' => 'Contador'])->syncPermissions([
            'cuentas.ver', 'cuentas.crear', 'cuentas.editar',
            'asientos.ver', 'asientos.crear', 'asientos.editar',
            'asientos.aprobar', 'asientos.anular',
            'reportes.ver',
        ]);

        Role::firstOrCreate(['name' => 'Auxiliar contable'])->syncPermissions([
            'cuentas.ver',
            'asientos.ver', 'asientos.crear',
        ]);

        Role::firstOrCreate(['name' => 'Consulta'])->syncPermissions([
            'cuentas.ver', 'asientos.ver', 'reportes.ver',
        ]);
    }
}
