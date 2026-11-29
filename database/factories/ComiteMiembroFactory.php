<?php

namespace Database\Factories;

use App\Enums\CargoComite;
use App\Enums\Rol;
use App\Models\ComiteMiembro;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Miembros del comité con BelongsToTenant: la convocatoria y el evaluador se crean en la misma
 * municipalidad; `de($convocatoria)` usa una existente.
 *
 * @extends Factory<ComiteMiembro>
 */
class ComiteMiembroFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'convocatoria_id' => fn (array $atributos): int => Convocatoria::factory()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'user_id' => fn (array $atributos): int => User::factory()->create(['rol' => Rol::Evaluador, 'tenant_id' => $atributos['tenant_id']])->id,
            'cargo' => CargoComite::Presidente,
            'resolucion_numero' => 'Resolución de Gerencia Municipal N.° 045-2026-GM',
            'resolucion_fecha' => '2026-11-20',
            'reemplazado_en' => null,
        ];
    }

    public function de(Convocatoria $convocatoria): static
    {
        return $this->state(fn (): array => ['tenant_id' => $convocatoria->tenant_id, 'convocatoria_id' => $convocatoria->id]);
    }
}
