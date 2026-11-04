<?php

namespace Database\Factories;

use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Solicitudes con BelongsToTenant: se crean con `tenant_id` explícito dentro de un contexto
 * global declarado (sinAislamiento) o con la municipalidad actual establecida.
 *
 * @extends Factory<SolicitudCambioPlan>
 */
class SolicitudCambioPlanFactory extends Factory
{
    /**
     * Solicitud pendiente enviada en el último mes por un RRHH de la municipalidad.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Municipalidad::factory(),
            'solicitada_por' => fn (array $atributos): int => User::factory()->create([
                'rol' => Rol::Rrhh,
                'tenant_id' => $atributos['tenant_id'],
            ])->id,
            'plan_actual_id' => Plan::factory(),
            'periodo_actual' => PeriodoContratado::Mensual,
            'precio_actual_centimos' => 29000,
            'plan_solicitado_id' => Plan::factory(),
            'periodo_solicitado' => PeriodoContratado::Anual,
            'comentario' => fake()->sentence(10),
            'estado' => EstadoSolicitudCambioPlan::Pendiente,
            'enviada_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 month', '-1 day')),
        ];
    }

    /**
     * Aprobada con el precio vigente del plan solicitado para el periodo solicitado.
     */
    public function aprobada(User $por): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => EstadoSolicitudCambioPlan::Aprobada,
            'resuelta_por' => $por->id,
            'resuelta_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
            'precio_aplicado_centimos' => $this->precioSolicitado($atributos),
        ]);
    }

    public function rechazada(User $por, string $observacion = 'No corresponde por ahora.'): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => EstadoSolicitudCambioPlan::Rechazada,
            'resuelta_por' => $por->id,
            'resuelta_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
            'observacion' => $observacion,
        ]);
    }

    public function retirada(User $por): static
    {
        return $this->state(fn (array $atributos): array => [
            'estado' => EstadoSolicitudCambioPlan::Retirada,
            'retirada_por' => $por->id,
            'retirada_en' => CarbonImmutable::instance(fake()->dateTimeBetween('-1 day')),
        ]);
    }

    /**
     * @param  array<string, mixed>  $atributos
     */
    private function precioSolicitado(array $atributos): int
    {
        $plan = $atributos['plan_solicitado_id'];
        $periodo = $atributos['periodo_solicitado'];

        if (is_int($plan)) {
            $plan = Plan::query()->find($plan);
        }

        if ($plan instanceof Plan) {
            return $plan->precio($periodo instanceof PeriodoContratado ? $periodo : PeriodoContratado::from((string) $periodo));
        }

        return 290000;
    }
}
