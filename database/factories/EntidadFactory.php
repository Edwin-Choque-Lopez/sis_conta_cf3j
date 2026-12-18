<?php

namespace Database\Factories;

use App\Models\Entidad;
use Illuminate\Database\Eloquent\Factories\Factory;

// Entidades de prueba con datos válidos
class EntidadFactory extends Factory
{
    protected $model = Entidad::class;

    // Por defecto una empresa con NIT
    public function definition(): array
    {
        return [
            'tipo_entidad' => 'EMPRESA',
            'tipo_documento' => 'NIT',
            'nit_ci' => (string) fake()->unique()->numberBetween(100000000, 999999999),
            'razon_social' => fake()->randomElement(['DISTRIBUIDORA ORURO', 'FERRETERÍA EL PROGRESO', 'IMPRENTA SAN JOSÉ']).' S.R.L. '.fake()->unique()->numberBetween(1, 9999),
            'estado' => true,
        ];
    }

    // Persona con CI (el nombre solo lleva letras)
    public function persona(): static
    {
        return $this->state(fn () => [
            'tipo_entidad' => 'PERSONA',
            'tipo_documento' => 'CI',
            'nit_ci' => (string) fake()->unique()->numberBetween(1000000, 9999999),
            'razon_social' => mb_strtoupper(fake()->unique()->randomElement(['Juan Pérez Mamani', 'María Quispe Flores', 'Luis Choque Mamani',
                'Ana Condori Vargas', 'Pedro Gutiérrez López', 'Rosa Mamani Copa', 'Carlos Rojas Torrez', 'Elena Vargas Choque'])),
        ]);
    }

    // Otro tipo de entidad (institución, asociación...) con NIT
    public function otro(): static
    {
        return $this->state(fn () => [
            'tipo_entidad' => 'OTRO',
            'tipo_documento' => 'NIT',
            'razon_social' => 'ASOCIACIÓN DE COMERCIANTES '.fake()->unique()->numberBetween(1, 9999),
        ]);
    }

    // Entidad desactivada
    public function inactiva(): static
    {
        return $this->state(fn () => ['estado' => false]);
    }
}
