<?php

namespace Database\Factories;

use App\Enums\NivelFormacion;
use App\Models\FormacionAcademica;
use App\Models\Postulante;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FormacionAcademica>
 */
class FormacionAcademicaFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'postulante_id' => Postulante::factory(),
            'nivel' => fake()->randomElement(NivelFormacion::cases()),
            'institucion' => fake()->company(),
            'carrera' => fake()->jobTitle(),
            'fecha_obtencion' => fake()->dateTimeBetween('-20 years', '-1 year')->format('Y-m-d'),
        ];
    }
}
