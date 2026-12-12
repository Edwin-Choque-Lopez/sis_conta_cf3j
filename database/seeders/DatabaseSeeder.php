<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // [CONFIG] Roles y permisos de Spatie
        $this->call(RolesPermisosSeeder::class);

        // [CONFIG] Usuario administrador inicial (cambiar la contraseña antes de producción)
        $admin = User::firstOrCreate(
            ['email' => 'admin@campoferial.test'],
            ['name' => 'Administrador', 'password' => 'password'], // el cast 'hashed' del modelo la encripta
        );
        $admin->syncRoles(['Administrador']);
    }
}
