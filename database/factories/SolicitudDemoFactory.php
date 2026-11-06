<?php

namespace Database\Factories;

use App\Enums\EstadoSolicitudDemo;
use App\Models\SolicitudDemo;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SolicitudDemo>
 */
class SolicitudDemoFactory extends Factory
{
    /**
     * Solicitud pendiente recibida en el último mes, con todos sus datos de contacto.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $recibida = CarbonImmutable::instance(fake()->dateTimeBetween('-1 month', '-1 day'));

        return [
            'nombre' => fake()->name(),
            'cargo' => 'Jefe de Recursos Humanos',
            'municipalidad_declarada' => 'Municipalidad Distrital de '.fake()->city(),
            'correo' => fake()->unique()->safeEmail(),
            'celular' => '9'.fake()->numerify('########'),
            'mensaje' => fake()->sentence(12),
            'politica_aceptada_en' => $recibida,
            'politica_version' => config('municas.politica_privacidad_version'),
            'recibida_en' => $recibida,
            'estado' => EstadoSolicitudDemo::Pendiente,
        ];
    }

    public function atendida(?User $por = null): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => EstadoSolicitudDemo::Atendida,
            'atendida_por' => $por?->id,
            'atendida_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
        ]);
    }

    /**
     * Descartada como spam: queda anonimizada en la misma operación (FR-020a).
     */
    public function descartada(?User $por = null): static
    {
        return $this->anonimizada()->state(fn (array $atributos): array => [
            'estado' => EstadoSolicitudDemo::Descartada,
            'atendida_por' => $por?->id,
            'atendida_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
        ]);
    }

    public function anonimizada(): static
    {
        return $this->state(fn (array $atributos): array => [
            ...array_fill_keys(SolicitudDemo::CAMPOS_DE_CONTACTO, null),
            'anonimizada_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
        ]);
    }
}
