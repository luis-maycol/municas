<?php

namespace Database\Factories;

use App\Models\Auditoria;
use App\Models\Municipalidad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Auditoria>
 */
class AuditoriaFactory extends Factory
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
            'actor_id' => null,
            'accion' => 'municipalidad.registrada',
            'sujeto_tipo' => null,
            'sujeto_id' => null,
            'detalle' => null,
        ];
    }
}
