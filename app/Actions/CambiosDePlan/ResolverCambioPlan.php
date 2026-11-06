<?php

namespace App\Actions\CambiosDePlan;

use App\Actions\Municipalidades\AsignarPlan;
use App\Enums\EstadoSolicitudCambioPlan;
use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Notifications\CambioPlanResuelto;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * El Súper Admin aprueba o rechaza una solicitud de cambio de plan pendiente (FR-026 a FR-031,
 * R-25). Todo va en una transacción sobre el Primary y sin bloquear filas:
 *
 * - La sentencia condicional `WHERE estado = 'pendiente'` resuelve una sola vez, también ante
 *   resoluciones o retiradas simultáneas.
 * - Al aprobar, el precio vigente del plan solicitado debe ser el que vio el Súper Admin, y
 *   `AsignarPlan::ejecutarSiEstaActiva()` aplica plan, periodo y precio solo si la municipalidad
 *   sigue activa; si no, la excepción revierte también la resolución.
 *
 * El correo a cada RRHH activo sale después del commit: si hubo rollback, no se envía nada.
 */
class ResolverCambioPlan
{
    public const YA_RESUELTA = 'La solicitud ya fue resuelta.';

    public const PRECIO_CAMBIADO = 'El precio del plan cambió desde la solicitud. Verificar el nuevo monto antes de aprobar.';

    public const MUNICIPALIDAD_NO_ACTIVA = 'La municipalidad no está activa; la solicitud solo puede rechazarse.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly AsignarPlan $asignarPlan,
    ) {}

    /**
     * @throws ValidationException si ya fue resuelta, el precio cambió o la municipalidad no está activa
     */
    public function ejecutar(SolicitudCambioPlan $solicitud, bool $aprobar, ?string $observacion, ?int $precioEsperado, User $superAdmin): void
    {
        $notificacion = DB::transaction(function () use ($solicitud, $aprobar, $observacion, $precioEsperado, $superAdmin): CambioPlanResuelto {
            $solicitud = SolicitudCambioPlan::query()->useWritePdo()->findOrFail($solicitud->id);
            $plan = Plan::query()->useWritePdo()->findOrFail($solicitud->plan_solicitado_id);
            $precioVigente = $plan->precio($solicitud->periodo_solicitado);

            $filas = SolicitudCambioPlan::query()
                ->whereKey($solicitud->id)
                ->where('estado', EstadoSolicitudCambioPlan::Pendiente)
                ->update([
                    'estado' => $aprobar ? EstadoSolicitudCambioPlan::Aprobada : EstadoSolicitudCambioPlan::Rechazada,
                    'resuelta_por' => $superAdmin->id,
                    'resuelta_en' => $this->reloj->ahora()->format('Y-m-d H:i:s.u'),
                    'observacion' => $aprobar ? null : $observacion,
                    'precio_aplicado_centimos' => $aprobar ? $precioVigente : null,
                ]);

            if ($filas === 0) {
                throw ValidationException::withMessages(['estado' => self::YA_RESUELTA]);
            }

            $municipalidad = Municipalidad::query()->useWritePdo()->findOrFail($solicitud->tenant_id);

            if ($aprobar) {
                $this->aplicar($solicitud, $municipalidad, $plan, $precioVigente, $precioEsperado, $superAdmin);
            } else {
                $this->auditor->registrar('cambio_plan.rechazado', $solicitud, ['solicitud_id' => $solicitud->id], actor: $superAdmin);
            }

            return new CambioPlanResuelto(
                $municipalidad->id,
                $municipalidad->razon_social,
                $municipalidad->slug,
                $aprobar,
                $plan->nombre,
                $solicitud->periodo_solicitado,
                $aprobar ? $precioVigente : null,
                $aprobar ? null : $observacion,
            );
        });

        Notification::send($this->rrhhActivosDe($solicitud->tenant_id), $notificacion);
    }

    /**
     * @throws ValidationException si el precio cambió o la municipalidad no está activa
     */
    private function aplicar(SolicitudCambioPlan $solicitud, Municipalidad $municipalidad, Plan $plan, int $precioVigente, ?int $precioEsperado, User $superAdmin): void
    {
        if ($precioVigente !== $precioEsperado) {
            throw ValidationException::withMessages(['precio_esperado_centimos' => self::PRECIO_CAMBIADO]);
        }

        $antes = ['plan_id' => $municipalidad->plan_id, 'periodo' => $municipalidad->periodo->value];

        if (! $this->asignarPlan->ejecutarSiEstaActiva($municipalidad, $plan, $solicitud->periodo_solicitado)) {
            throw ValidationException::withMessages(['decision' => self::MUNICIPALIDAD_NO_ACTIVA]);
        }

        $this->auditor->registrar('cambio_plan.aprobado', $solicitud, [
            'solicitud_id' => $solicitud->id,
            'antes' => $antes,
            'despues' => ['plan_id' => $plan->id, 'periodo' => $solicitud->periodo_solicitado->value],
            'precio_aplicado_centimos' => $precioVigente,
        ], actor: $superAdmin);
    }

    /**
     * @return Collection<int, User>
     */
    private function rrhhActivosDe(int $tenantId): Collection
    {
        return User::query()
            ->where('tenant_id', $tenantId)
            ->where('rol', Rol::Rrhh)
            ->whereNull('desactivado_en')
            ->get();
    }
}
