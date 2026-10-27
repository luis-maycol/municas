<?php

namespace Database\Factories;

use App\Models\ExperienciaLaboral;
use App\Models\Postulante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExperienciaLaboral>
 */
class ExperienciaLaboralFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $inicio = fake()->dateTimeBetween('-15 years', '-2 years');

        return [
            'postulante_id' => Postulante::factory(),
            'entidad' => fake()->company(),
            'cargo' => fake()->jobTitle(),
            'funciones' => fake()->sentence(),
            'fecha_inicio' => $inicio->format('Y-m-d'),
            'fecha_fin' => fake()->dateTimeBetween($inicio, '-1 month')->format('Y-m-d'),
            'actual' => false,
            'es_sector_publico' => fake()->boolean(),
        ];
    }

    /**
     * Experiencia en curso: sin fecha de fin (lo exige el CHECK de la tabla).
     */
    public function actual(): static
    {
        return $this->state(fn (array $attributes) => [
            'fecha_fin' => null,
            'actual' => true,
        ]);
    }
}
