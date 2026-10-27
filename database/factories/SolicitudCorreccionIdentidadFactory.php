<?php

namespace Database\Factories;

use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolicitudCorreccionIdentidad>
 */
class SolicitudCorreccionIdentidadFactory extends Factory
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
            'campo' => 'nombres',
            'valor_actual' => fake()->name(),
            'valor_solicitado' => fake()->name(),
            'motivo' => fake()->sentence(),
            'estado' => EstadoSolicitud::Pendiente,
            'revisada_por' => null,
            'revisada_en' => null,
            'observacion' => null,
            'notificada_en' => null,
            'revision_vence_en' => now()->addWeek(),
            'datos_suprimidos_en' => null,
        ];
    }
}
