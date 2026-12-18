<?php

namespace Database\Factories;

use App\Models\Personal;
use App\Models\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

// Usuarios de prueba: cada uno con su propio personal y la contraseña "password1"
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    // Contraseña cifrada una sola vez para que las pruebas sean rápidas
    protected static ?string $password;

    // Valores por defecto
    public function definition(): array
    {
        return [
            'personal_id' => Personal::factory(),
            'email' => fake()->unique()->safeEmail(),
            'password_hash' => static::$password ??= Hash::make('password1'),
            'estado' => true,
        ];
    }

    // Usuario desactivado
    public function inactivo(): static
    {
        return $this->state(fn () => ['estado' => false]);
    }
}
