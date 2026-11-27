<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Enums\TipoComunicado;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Comunicados con BelongsToTenant: la convocatoria y quien publica se crean en la misma
 * municipalidad; `de($convocatoria)` usa una existente.
 *
 * @extends Factory<Comunicado>
 */
class ComunicadoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->publicada()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'tipo' => TipoComunicado::Comunicado,
            'titulo' => 'Comunicado N.° 1',
            'texto' => 'Se comunica a los postulantes el lugar de la entrevista personal.',
            'documento_id' => null,
            'publicado_por' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Rrhh, 'tenant_id' => $atributos['tenant_id']])->id,
            'publicado_en' => fn (): mixed => app(RelojDeBaseDeDatos::class)->ahora(),
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }
}
