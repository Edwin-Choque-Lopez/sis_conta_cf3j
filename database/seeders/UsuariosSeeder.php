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
        foreach (self::USUARIOS as $cf3j_correo => [$cf3j_ci, $cf3j_nombres, $cf3j_apellidos, $cf3j_cargo, $cf3j_rol, $cf3j_contrasena]) {
            // Primero el empleado (se identifica por su CI)
            $cf3j_empleado = Empleado::updateOrCreate(
                ['ci' => $cf3j_ci],
                ['nombres' => $cf3j_nombres, 'apellidos' => $cf3j_apellidos, 'cargo' => $cf3j_cargo, 'estado' => true],
            );

            // Luego su cuenta de acceso; el cast "hashed" cifra la contraseña
            $cf3j_usuario = Usuario::updateOrCreate(
                ['email' => $cf3j_correo],
                ['empleado_id' => $cf3j_empleado->id, 'password_hash' => $cf3j_contrasena, 'estado' => true],
            );

            // Un solo rol por usuario
            $cf3j_usuario->syncRoles([$cf3j_rol]);
        }
    }
}
