<?php

namespace Database\Factories;

use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Publicacion;
use App\Models\ResultadoPublicado;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Resultados publicados con BelongsToTenant: por defecto «apta» de una postulación enviada, en la
 * misma municipalidad y en una publicación nueva; `de($publicacion, $postulacion)` usa existentes.
 *
 * @extends Factory<ResultadoPublicado>
 */
class ResultadoPublicadoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'publicacion_id' => fn (array $atributos): int => Publicacion::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->enviada()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => Publicacion::query()->findOrFail($atributos['publicacion_id'])->convocatoria_id,
            ])->id,
            'puesto_id' => fn (array $atributos): int => Postulacion::query()->findOrFail($atributos['postulacion_id'])->puesto_id,
            'posicion' => 1,
            'codigo' => fn (array $atributos): string => Postulacion::query()->findOrFail($atributos['postulacion_id'])->codigo,
            'nombres' => fake()->name(),
            'dni_parcial' => '****'.fake()->numerify('####'),
            'resultado' => 'apta',
            'orden_merito' => null,
            'publico' => ['resultado' => 'apta'],
            'detalle' => null,
            'puede_reclamar' => true,
            'created_at' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
        ];
    }

    public function de(Publicacion $publicacion, Postulacion $postulacion): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $publicacion->tenant_id,
            'publicacion_id' => $publicacion->id,
            'postulacion_id' => $postulacion->id,
            'puesto_id' => $postulacion->puesto_id,
            'codigo' => $postulacion->codigo,
        ]);
    }
}
