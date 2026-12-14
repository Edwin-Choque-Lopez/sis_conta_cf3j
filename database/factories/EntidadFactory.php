<?php

namespace Database\Factories;

use App\Models\Entidad;
use Illuminate\Database\Eloquent\Factories\Factory;

// Entidades de prueba con datos válidos
class EntidadFactory extends Factory
{
    protected $model = Entidad::class;

    // Por defecto una empresa proveedora con NIT
    public function definition(): array
    {
        return [
            'tipo_persona' => 'JURIDICA',
            'tipo_entidad' => fake()->randomElement(array_keys(Entidad::TIPOS_ENTIDAD)),
            'nit_ci' => (string) fake()->unique()->numberBetween(100000000, 999999999),
            'razon_social' => fake()->randomElement(['DISTRIBUIDORA ORURO', 'FERRETERÍA EL PROGRESO', 'IMPRENTA SAN JOSÉ']).' S.R.L. '.fake()->unique()->numberBetween(1, 9999),
            'estado' => true,
        ];
    }

    // Persona natural con CI
    public function persona(): static
    {
        return $this->state(fn () => [
            'tipo_persona' => 'NATURAL',
            'nit_ci' => (string) fake()->unique()->numberBetween(1000000, 9999999),
            'razon_social' => 'JUAN PÉREZ '.fake()->unique()->numberBetween(1, 9999),
        ]);
    }

    // Entidad desactivada
    public function inactiva(): static
    {
        return $this->state(fn () => ['estado' => false]);
    }
}
