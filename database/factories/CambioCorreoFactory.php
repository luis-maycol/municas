<?php

namespace Database\Factories;

use App\Models\CambioCorreo;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CambioCorreo>
 */
class CambioCorreoFactory extends Factory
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
            'email_nuevo' => fake()->unique()->safeEmail(),
            'token_hash' => hash('sha256', Str::random(40)),
            'vence_en' => now()->addMinutes(60),
            'confirmado_en' => null,
        ];
    }
}
