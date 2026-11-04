<?php

namespace App\Actions\CambiosDePlan;

use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\PeriodoContratado;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RRHH solicita otro plan y periodo para su municipalidad (FR-024 a FR-026, FR-031, R-25).
 * Guarda una copia del plan, periodo y precio pactado actuales y la hora de envío de la BD. La
 * única pendiente por municipalidad la decide el `UNIQUE` de `pendiente_por_tenant`: de dos
 * envíos simultáneos solo uno entra, sin bloquear filas. El estado de la municipalidad, el plan
 * y la combinación se vuelven a comprobar en el Primary por defensa en profundidad.
 */
class SolicitarCambioPlan
{
    public const YA_HAY_PENDIENTE = 'Ya hay una solicitud de cambio de plan pendiente';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si la municipalidad no está activa, el plan no está disponible,
     *                             la combinación es la contratada o ya hay una pendiente
     */
    public function ejecutar(User $rrhh, Plan $plan, PeriodoContratado $periodo, string $comentario): SolicitudCambioPlan
    {
        $municipalidad = Municipalidad::query()->useWritePdo()->findOrFail($rrhh->tenant_id);
        $plan = Plan::query()->useWritePdo()->findOrFail($plan->id);

        if (! $municipalidad->estaActiva()) {
            throw ValidationException::withMessages(['plan_id' => 'La municipalidad no está activa: no se pueden solicitar cambios de plan.']);
        }

        if (! $plan->visible) {
            throw ValidationException::withMessages(['plan_id' => 'El plan elegido no está disponible.']);
        }

        if ($municipalidad->plan_id === $plan->id && $municipalidad->periodo === $periodo) {
            throw ValidationException::withMessages(['plan_id' => 'Ese plan con ese periodo ya es el contratado: el cambio debe ser a otro plan o a otro periodo.']);
        }

        try {
            return DB::transaction(function () use ($municipalidad, $rrhh, $plan, $periodo, $comentario): SolicitudCambioPlan {
                $solicitud = new SolicitudCambioPlan(['comentario' => $comentario]);
                $solicitud->forceFill([
                    'solicitada_por' => $rrhh->id,
                    'plan_actual_id' => $municipalidad->plan_id,
                    'periodo_actual' => $municipalidad->periodo,
                    'precio_actual_centimos' => $municipalidad->precio_pactado_centimos,
                    'plan_solicitado_id' => $plan->id,
                    'periodo_solicitado' => $periodo,
                    'estado' => EstadoSolicitudCambioPlan::Pendiente,
                    'enviada_en' => $this->reloj->ahora(),
                ])->save();

                $this->auditor->registrar('cambio_plan.solicitado', $solicitud, [
                    'solicitud_id' => $solicitud->id,
                    'plan_actual_id' => $municipalidad->plan_id,
                    'periodo_actual' => $municipalidad->periodo->value,
                    'plan_solicitado_id' => $plan->id,
                    'periodo_solicitado' => $periodo->value,
                ], actor: $rrhh);

                return $solicitud;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['plan_id' => self::YA_HAY_PENDIENTE]);
        }
    }
}
