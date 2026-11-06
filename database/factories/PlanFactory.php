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
        $mensual = fake()->numberBetween(100, 1500) * 100;

        return [
            'nombre' => 'Plan '.fake()->unique()->word(),
            'descripcion' => 'Municipalidades con '.fake()->numberBetween(1, 20).' convocatorias al año.',
            'max_convocatorias_activas' => fake()->numberBetween(1, 20),
            'max_usuarios' => fake()->numberBetween(1, 50),
            'max_almacenamiento_mb' => fake()->numberBetween(1, 10240),
            'precio_mensual_centimos' => $mensual,
            'precio_trimestral_centimos' => $mensual * 3 - 1000,
            'precio_anual_centimos' => $mensual * 10,
            'visible' => true,
            'orden' => fake()->numberBetween(1, 50),
        ];
    }

    /**
     * Plan oculto al público: nunca es el recomendado (CHECK de la migración).
     */
    public function oculto(): static
    {
        return $this->state(fn (): array => ['visible' => false, 'recomendado' => false]);
    }

    public function recomendado(): static
    {
        return $this->state(fn (): array => ['visible' => true, 'recomendado' => true]);
    }

    /**
     * Precios en céntimos con IGV incluido.
     */
    public function conPrecios(int $mensual, int $trimestral, int $anual): static
    {
        return $this->state(fn (): array => [
            'precio_mensual_centimos' => $mensual,
            'precio_trimestral_centimos' => $trimestral,
            'precio_anual_centimos' => $anual,
        ]);
    }
}
