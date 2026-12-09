<?php

namespace Database\Factories;

use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\ProcesoSeleccion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Fila de exclusión mutua con BelongsToTenant: la convocatoria se crea en la misma
 * municipalidad; `de($convocatoria)` usa una existente.
 *
 * @extends Factory<ProcesoSeleccion>
 */
class ProcesoSeleccionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }
}
