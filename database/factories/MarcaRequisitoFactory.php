<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Requisito;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Marcas con BelongsToTenant: por defecto «cumple» un requisito del puesto de la evaluación;
 * `de($evaluacion)` usa una existente. `noCumple()` agrega la observación obligatoria.
 *
 * @extends Factory<MarcaRequisito>
 */
class MarcaRequisitoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'evaluacion_id' => fn (array $atributos): int => Evaluacion::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'requisito_id' => fn (array $atributos): int => Requisito::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'puesto_id' => Evaluacion::query()->findOrFail($atributos['evaluacion_id'])->puesto_id,
            ])->id,
            'cumple' => true,
            'observacion' => null,
            'marcado_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Evaluador, 'tenant_id' => $atributos['tenant_id']])->id,
        ];
    }

    public function de(Evaluacion $evaluacion): static
    {
        return $this->state(fn (): array => ['tenant_id' => $evaluacion->tenant_id, 'evaluacion_id' => $evaluacion->id]);
    }

    public function noCumple(string $observacion = 'No acredita el requisito.'): static
    {
        return $this->state(fn (): array => ['cumple' => false, 'observacion' => $observacion]);
    }
}
