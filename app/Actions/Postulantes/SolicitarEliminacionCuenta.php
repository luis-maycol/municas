<?php

namespace App\Actions\Postulantes;

use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Solicitud de eliminación de la cuenta (derechos ARCO), que revisa el Súper Admin. Una sola
 * pendiente por postulante: el bloqueo de su fila evita dos solicitudes simultáneas (FR-019).
 */
class SolicitarEliminacionCuenta
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @throws ValidationException si ya tiene una solicitud pendiente
     */
    public function ejecutar(Postulante $postulante, ?string $motivo): SolicitudEliminacionCuenta
    {
        return DB::transaction(function () use ($postulante, $motivo): SolicitudEliminacionCuenta {
            $postulante = Postulante::query()->lockForUpdate()->findOrFail($postulante->id);

            if ($postulante->solicitudesEliminacion()->where('estado', EstadoSolicitud::Pendiente)->exists()) {
                throw ValidationException::withMessages(['motivo' => 'Ya tienes una solicitud de eliminación de cuenta pendiente de revisión.']);
            }

            $solicitud = new SolicitudEliminacionCuenta(['motivo' => $motivo, 'estado' => EstadoSolicitud::Pendiente]);
            $postulante->solicitudesEliminacion()->save($solicitud);

            $this->auditor->registrar('cuenta.eliminacion_solicitada', $solicitud, actor: $postulante->user);

            return $solicitud;
        });
    }
}
