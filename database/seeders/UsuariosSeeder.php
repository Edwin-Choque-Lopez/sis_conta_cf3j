<?php

namespace Database\Seeders;

use App\Models\Empleado;
use App\Models\Usuario;
use Illuminate\Database\Seeder;

// Crea un empleado y su usuario por cada rol (contraseñas sencillas solo para desarrollo)
class UsuariosSeeder extends Seeder
{
    // Usuarios iniciales: correo => [ci, nombres, apellidos, cargo, rol, contraseña]
    public const USUARIOS = [
        'admin@campoferial3dejulio.com' => ['1000001', 'Administrador', 'Del Sistema', 'Administrador de Sistemas', Usuario::ROL_SUPER_ADMINISTRADOR, 'admin123'],
        'contador@campoferial3dejulio.com' => ['1000002', 'Contador', 'General', 'Contador General', Usuario::ROL_CONTADOR, 'contador123'],
    ];

    public function run(): void
    {
        foreach (self::USUARIOS as $correo => [$ci, $nombres, $apellidos, $cargo, $rol, $contrasena]) {
            // Primero el empleado (se identifica por su CI)
            $empleado = Empleado::updateOrCreate(
                ['ci' => $ci],
                ['nombres' => $nombres, 'apellidos' => $apellidos, 'cargo' => $cargo, 'estado' => true],
            );

            // Luego su cuenta de acceso; el cast "hashed" cifra la contraseña
            $usuario = Usuario::updateOrCreate(
                ['email' => $correo],
                ['empleado_id' => $empleado->id, 'password_hash' => $contrasena, 'estado' => true],
            );

            // Un solo rol por usuario
            $usuario->syncRoles([$rol]);
        }
    }
}
