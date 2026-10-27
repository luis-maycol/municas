<?php

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plan>
 */
class PlanFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nombre' => 'Plan '.fake()->unique()->word(),
            'max_convocatorias_activas' => fake()->numberBetween(1, 20),
            'max_usuarios' => fake()->numberBetween(1, 50),
            'max_almacenamiento_mb' => fake()->numberBetween(1, 10240),
        ];
    }
}
