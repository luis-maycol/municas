<?php

namespace Database\Factories;

use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Invitacion>
 */
class InvitacionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'email' => fake()->unique()->safeEmail(),
            'nombre' => fake()->name(),
            'rol' => Rol::Rrhh,
            'token_hash' => hash('sha256', Str::random(40)),
            'estado' => EstadoInvitacion::Pendiente,
            'vence_en' => now()->addDays(config('municas.invitacion_dias')),
            'usada_en' => null,
            'invitado_por' => null,
        ];
    }

    public function usada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoInvitacion::Usada,
            'usada_en' => now(),
        ]);
    }

    public function reemplazada(): static
    {
        return $this->state(fn (array $attributes) => [
            'estado' => EstadoInvitacion::Reemplazada,
        ]);
    }
}
