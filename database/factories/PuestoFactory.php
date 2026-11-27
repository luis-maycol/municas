<?php

namespace Database\Factories;

use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Puestos con BelongsToTenant: la convocatoria se crea en la misma municipalidad del puesto;
 * para usar una existente, `de($convocatoria)` fija ambas columnas a la vez.
 *
 * @extends Factory<Puesto>
 */
class PuestoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
            ])->id,
            'cargo' => fake()->randomElement([
                'Asistente administrativo',
                'Especialista en recursos humanos',
                'Técnico en soporte informático',
                'Promotor social',
                'Ingeniero residente de obra',
            ]),
            'unidad_organica' => fake()->randomElement([
                'Subgerencia de Recursos Humanos',
                'Gerencia de Desarrollo Social',
                'Oficina de Tecnologías de la Información',
            ]),
            'plazas' => fake()->numberBetween(1, 3),
            'remuneracion_centimos' => fake()->numberBetween(15, 45) * 10000,
            'lugar_prestacion' => 'Sede central de la municipalidad',
            'duracion_contrato' => 'Tres meses, renovable',
            'orden' => 1,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $convocatoria->tenant_id,
            'convocatoria_id' => $convocatoria->id,
        ]);
    }
}
