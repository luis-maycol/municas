<?php

namespace Database\Factories;

use App\Models\Postulante;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Sin `for($cuenta)` crea su User, que es un modelo con BelongsToTenant: hay que llamarla
 * dentro de un contexto global declarado (helper `crearPostulante()` de las pruebas).
 *
 * @extends Factory<Postulante>
 */
class PostulanteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory()->postulante(),
            'dni' => fake()->unique()->numerify('########'),
            'nombres' => fake()->name(),
            'fecha_nacimiento' => fake()->dateTimeBetween('-60 years', '-18 years')->format('Y-m-d'),
            'celular' => fake()->numerify('9########'),
            'politica_aceptada_en' => now(),
            'politica_version' => config('municas.politica_privacidad_version'),
            'anonimizado_en' => null,
        ];
    }
}
