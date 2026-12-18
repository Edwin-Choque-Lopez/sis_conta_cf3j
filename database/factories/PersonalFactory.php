<?php

namespace Database\Factories;

use App\Models\Empleado;
use Illuminate\Database\Eloquent\Factories\Factory;

// Empleados de prueba con datos válidos (solo letras en nombres, CI numérico)
class EmpleadoFactory extends Factory
{
    protected $model = Empleado::class;

    // Valores por defecto
    public function definition(): array
    {
        return [
            'ci' => (string) fake()->unique()->numberBetween(1000000, 9999999),
            'nombres' => fake()->randomElement(['Juan', 'María', 'Luis Alberto', 'Ana Lucía', 'Pedro', 'Rosa']),
            'apellidos' => fake()->randomElement(['Mamani Quispe', 'Choque López', 'Flores', 'Gutiérrez Rojas']),
            'cargo' => fake()->randomElement(['Contador General', 'Auxiliar Contable', 'Cajero', 'Secretaria']),
            'estado' => true,
        ];
    }

    // Empleado desactivado
    public function inactivo(): static
    {
        return $this->state(fn () => ['estado' => false]);
    }
}
