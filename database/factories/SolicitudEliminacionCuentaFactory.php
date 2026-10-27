<?php

namespace Database\Factories;

use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolicitudEliminacionCuenta>
 */
class SolicitudEliminacionCuentaFactory extends Factory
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
            'motivo' => fake()->sentence(),
            'estado' => EstadoSolicitud::Pendiente,
            'revisada_por' => null,
            'revisada_en' => null,
            'observacion' => null,
        ];
    }
}
