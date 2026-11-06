<?php

namespace App\Actions\Demos;

use App\Enums\EstadoSolicitudDemo;
use App\Models\SolicitudDemo;
use App\Models\User;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Descarta como spam una solicitud de demo pendiente (FR-020a, R-26): en una transacción
 * cambia a `descartada` con una sentencia condicional y la anonimiza, porque no hay motivo
 * para conservar los datos de contacto de un envío no legítimo. Audita `demo.descartada`.
 */
class DescartarSolicitudDemo
{
    public function __construct(
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly AnonimizarSolicitudDemo $anonimizar,
    ) {}

    /**
     * @throws ValidationException si ya no está pendiente
     */
    public function ejecutar(SolicitudDemo $solicitud, User $superAdmin): void
    {
        DB::transaction(function () use ($solicitud, $superAdmin): void {
            $filas = SolicitudDemo::query()
                ->whereKey($solicitud->id)
                ->where('estado', EstadoSolicitudDemo::Pendiente)
                ->update([
                    'estado' => EstadoSolicitudDemo::Descartada,
                    'atendida_por' => $superAdmin->id,
                    'atendida_en' => $this->reloj->ahora()->format('Y-m-d H:i:s.u'),
                ]);

            if ($filas === 0) {
                throw ValidationException::withMessages(['estado' => 'Esta solicitud ya no está pendiente.']);
            }

            $this->anonimizar->ejecutar($solicitud, $superAdmin, auditar: false);

            $this->auditor->registrar('demo.descartada', $solicitud->refresh(), ['solicitud_id' => $solicitud->id], actor: $superAdmin);
        });
    }
}
