<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

// Crea un usuario de prueba por cada rol (contraseñas sencillas solo para desarrollo: cambiarlas en producción)
class UsuariosSeeder extends Seeder
{
    // Usuarios iniciales: correo => [nombre, rol, contraseña]
    public const USUARIOS = [
        'admin@campoferial3dejulio.com' => ['Administrador del Sistema', User::ROL_SUPER_ADMINISTRADOR, 'admin123'],
        'contador@campoferial3dejulio.com' => ['Contador General', User::ROL_CONTADOR, 'contador123'],
    ];

    public function run(): void
    {
        foreach (self::USUARIOS as $correo => [$nombre, $rol, $contrasena]) {
            // Crea o actualiza el usuario; el cast "hashed" del modelo cifra la contraseña
            $usuario = User::updateOrCreate(
                ['email' => $correo],
                ['name' => $nombre, 'password' => $contrasena],
            );

            // Deja al usuario solo con su rol
            $usuario->syncRoles([$rol]);
        }
    }
}
