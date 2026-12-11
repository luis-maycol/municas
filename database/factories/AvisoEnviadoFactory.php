<?php

namespace Database\Factories;

use App\Enums\TipoAviso;
use App\Models\AvisoEnviado;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Avisos con BelongsToTenant: por defecto el de «postulación recibida» de una postulación enviada
 * de la misma municipalidad, ya enviado; `reclamado()` lo deja sin `enviado_en`.
 *
 * @extends Factory<AvisoEnviado>
 */
class AvisoEnviadoFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'postulacion_id' => fn (array $atributos): int => Postulacion::factory()->enviada()->create(['tenant_id' => $atributos['tenant_id']])->id,
            'tipo' => TipoAviso::PostulacionRecibida,
            'referencia' => fn (array $atributos): int => $atributos['postulacion_id'],
            'notificacion_id' => fn (): string => (string) Str::uuid(),
            'enviado_en' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
            'created_at' => fn () => app(RelojDeBaseDeDatos::class)->ahora(),
        ];
    }

    /**
     * Reclamado por una notificación que todavía no se confirmó como enviada.
     */
    public function reclamado(): static
    {
        return $this->state(fn (): array => ['enviado_en' => null]);
    }

    public function enviado(): static
    {
        return $this->state(fn (): array => ['enviado_en' => fn () => app(RelojDeBaseDeDatos::class)->ahora()]);
    }
}
