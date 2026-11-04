<?php

namespace App\Actions\CambiosDePlan;

use App\Enums\EstadoSolicitudCambioPlan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Un RRHH de la municipalidad retira la solicitud pendiente (FR-025, FR-031, R-25). La
 * sentencia condicional `WHERE estado = 'pendiente'` resuelve una retirada simultánea a la
 * resolución del Súper Admin sin bloquear filas: solo una de las dos cambia la fila.
 */
class RetirarCambioPlan
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si la solicitud ya no está pendiente
     */
    public function ejecutar(SolicitudCambioPlan $solicitud, User $rrhh): void
    {
        DB::transaction(function () use ($solicitud, $rrhh): void {
            $filas = SolicitudCambioPlan::query()
                ->whereKey($solicitud->id)
                ->where('estado', EstadoSolicitudCambioPlan::Pendiente)
                ->update([
                    'estado' => EstadoSolicitudCambioPlan::Retirada,
                    'retirada_por' => $rrhh->id,
                    'retirada_en' => $this->reloj->ahora()->format('Y-m-d H:i:s.u'),
                ]);

            if ($filas === 0) {
                throw ValidationException::withMessages(['estado' => 'La solicitud ya no está pendiente.']);
            }

            $this->auditor->registrar('cambio_plan.retirado', $solicitud->refresh(), ['solicitud_id' => $solicitud->id], actor: $rrhh);
        });
    }
}
