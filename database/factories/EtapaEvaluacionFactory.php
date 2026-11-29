<?php

namespace Database\Factories;

use App\Enums\TipoEtapaEvaluacion;
use App\Models\Convocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Municipalidad;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Etapas evaluables con BelongsToTenant: la convocatoria se crea en la misma municipalidad;
 * `de($convocatoria)` usa una existente.
 *
 * @extends Factory<EtapaEvaluacion>
 */
class EtapaEvaluacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'tipo' => TipoEtapaEvaluacion::Curricular,
            'peso_porcentaje' => 50,
            'puntaje_maximo' => '100.00',
            'puntaje_minimo' => '60.00',
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }
}
