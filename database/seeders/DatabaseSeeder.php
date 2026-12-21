<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

// Carga los datos iniciales del sistema (php artisan db:seed)
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        // El orden importa: primero los roles, luego los usuarios que los usan
        $this->call([
            RolesPermisosSeeder::class,
            UsuariosSeeder::class,
            PlanCuentasSeeder::class,
            PersonalEntidadesSeeder::class,
        ]);
    }
}
