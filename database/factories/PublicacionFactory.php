<?php

namespace Database\Factories;

use App\Enums\EtapaDeResultados;
use App\Enums\Rol;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Publicaciones con BelongsToTenant: por defecto la original (número 1) de la etapa curricular,
 * sobre un acta nueva de la misma convocatoria y sin plazo de reclamos; `de($convocatoria)` usa
 * una existente y `conPlazo()` fija el plazo.
 *
 * @extends Factory<Publicacion>
 */
class PublicacionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'etapa' => EtapaDeResultados::Curricular,
            'numero' => 1,
            'acta_id' => fn (array $atributos): int => Acta::factory()->create([
                'tenant_id' => $atributos['tenant_id'],
                'convocatoria_id' => $atributos['convocatoria_id'],
                'etapa' => $atributos['etapa'],
            ])->id,
            'publicada_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Rrhh, 'tenant_id' => $atributos['tenant_id']])->id,
            'publicada_en' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
            'reclamos_inicio_en' => null,
            'reclamos_fin_en' => null,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }

    public function conPlazo(CarbonImmutable $inicio, CarbonImmutable $fin): static
    {
        return $this->state(fn (): array => ['reclamos_inicio_en' => $inicio, 'reclamos_fin_en' => $fin]);
    }
}
