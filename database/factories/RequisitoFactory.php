<?php

namespace Database\Factories;

use App\Enums\GrupoRequisito;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Requisitos con BelongsToTenant: el puesto se crea en la misma municipalidad del requisito;
 * para usar uno existente, `de($puesto)` fija ambas columnas a la vez.
 *
 * @extends Factory<Requisito>
 */
class RequisitoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'puesto_id' => fn (array $atributos): int => Puesto::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
            ])->id,
            'grupo' => GrupoRequisito::Formacion,
            'descripcion' => fake()->randomElement([
                'Bachiller en Administración, Contabilidad o Economía.',
                'Título técnico en Computación e Informática.',
                'Egresado universitario en Trabajo Social o Psicología.',
            ]),
            'orden' => 1,
        ];
    }

    public function de(Puesto $puesto): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $puesto->tenant_id,
            'puesto_id' => $puesto->id,
        ]);
    }
}
