<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rol' => Rol::Postulante,
            'tenant_id' => null,
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
            // Columnas que lee `usuario.activo`: definidas para que el modo estricto no falle
            // con un modelo creado por la factory sin releerlo de la BD.
            'desactivado_en' => null,
            'sesiones_invalidadas_en' => null,
            'anonimizado_en' => null,
        ];
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function superAdmin(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::SuperAdmin,
            'tenant_id' => null,
        ]);
    }

    public function rrhh(Municipalidad $municipalidad): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Rrhh,
            'tenant_id' => $municipalidad->id,
        ]);
    }

    public function evaluador(Municipalidad $municipalidad): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Evaluador,
            'tenant_id' => $municipalidad->id,
        ]);
    }

    public function postulante(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Postulante,
            'tenant_id' => null,
        ]);
    }

    public function desactivado(): static
    {
        return $this->state(fn (array $attributes) => [
            'desactivado_en' => now(),
        ]);
    }

    /**
     * Doble factor ya configurado y confirmado.
     */
    public function conDobleFactor(): static
    {
        return $this->withTwoFactor();
    }
}
