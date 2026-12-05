<?php

namespace App\Actions\Postulantes;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudEliminacionCuenta;
use App\Services\Auditor;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Solicitud de eliminación de la cuenta (derechos ARCO), que revisa el Súper Admin. Una sola
 * pendiente por postulante: el bloqueo de su fila evita dos solicitudes simultáneas (FR-019).
 * No se admite con una postulación enviada en una convocatoria abierta (FR-039, R-98).
 */
class SolicitarEliminacionCuenta
{
    public const string MOTIVO_DE_BLOQUEO = 'Tienes postulaciones enviadas en convocatorias abiertas. Retíralas o espera a que cierren para eliminar tu cuenta.';

    public function __construct(
        private readonly Auditor $auditor,
        private readonly PostulacionesAbiertasDelPostulante $postulacionesAbiertas,
    ) {}

    /**
     * @throws ValidationException si tiene una postulación abierta o ya una solicitud pendiente
     */
    public function ejecutar(Postulante $postulante, ?string $motivo): SolicitudEliminacionCuenta
    {
        return DB::transaction(function () use ($postulante, $motivo): SolicitudEliminacionCuenta {
            $postulante = Postulante::query()->lockForUpdate()->findOrFail($postulante->id);

            if ($postulante->solicitudesEliminacion()->where('estado', EstadoSolicitud::Pendiente)->exists()) {
                throw ValidationException::withMessages(['motivo' => 'Ya tienes una solicitud de eliminación de cuenta pendiente de revisión.']);
            }

            if ($this->postulacionesAbiertas->existe($postulante)) {
                throw ValidationException::withMessages(['motivo' => self::MOTIVO_DE_BLOQUEO]);
            }

            $solicitud = new SolicitudEliminacionCuenta(['motivo' => $motivo, 'estado' => EstadoSolicitud::Pendiente]);
            $postulante->solicitudesEliminacion()->save($solicitud);

            $this->auditor->registrar('cuenta.eliminacion_solicitada', $solicitud, actor: $postulante->user);

            return $solicitud;
        });
    }
}
