<?php

namespace App\Actions\Postulantes;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Models\Postulante;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\User;
use App\Notifications\CorreccionIdentidadResuelta;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * El Súper Admin aprueba (aplica el valor y audita `identidad.corregida` solo con campo,
 * solicitud y resultado: ningún valor, para que la anonimización de la cuenta no deje datos
 * del postulante en la auditoría, FR-019) o rechaza con observación; en ambos casos se notifica al
 * postulante (FR-010a). Al aprobar vuelve a consultar el puerto: una postulación abierta
 * desde que se pidió también la bloquea (FR-010c).
 */
class ResolverCorreccionIdentidad
{
    public function __construct(
        private readonly PostulacionesAbiertasDelPostulante $postulacionesAbiertas,
        private readonly Auditor $auditor,
        private readonly RelojDeBaseDeDatos $reloj,
    ) {}

    /**
     * @throws ValidationException si ya fue resuelta, si hay una postulación abierta o si el DNI ya es de otro postulante
     */
    public function ejecutar(SolicitudCorreccionIdentidad $solicitud, EstadoSolicitud $estado, ?string $observacion, User $revisor): void
    {
        DB::transaction(function () use ($solicitud, $estado, $observacion, $revisor): void {
            $solicitud = SolicitudCorreccionIdentidad::query()->lockForUpdate()->findOrFail($solicitud->id);

            if ($solicitud->estado !== EstadoSolicitud::Pendiente) {
                throw ValidationException::withMessages(['estado' => 'La solicitud ya fue resuelta.']);
            }

            $postulante = Postulante::query()->lockForUpdate()->findOrFail($solicitud->postulante_id);

            if ($estado === EstadoSolicitud::Aprobada) {
                $this->aplicar($solicitud, $postulante, $revisor);
            }

            $ahora = $this->reloj->ahora();
            $solicitud->forceFill([
                'estado' => $estado,
                'observacion' => $observacion,
                'revisada_por' => $revisor->id,
                'revisada_en' => $ahora,
                'notificada_en' => $ahora,
            ])->save();

            $postulante->user->notify(new CorreccionIdentidadResuelta(
                $solicitud->etiquetaDelCampo(),
                $estado === EstadoSolicitud::Aprobada,
                $observacion,
            ));
        });
    }

    private function aplicar(SolicitudCorreccionIdentidad $solicitud, Postulante $postulante, User $revisor): void
    {
        if ($this->postulacionesAbiertas->existe($postulante)) {
            throw ValidationException::withMessages(['estado' => SolicitarCorreccionIdentidad::motivoPorPostulacionAbierta()]);
        }

        $nuevo = (string) $solicitud->valor_solicitado;

        if ($solicitud->campo === 'dni' && Postulante::query()->where('dni', $nuevo)->whereKeyNot($postulante->id)->exists()) {
            throw ValidationException::withMessages(['estado' => 'Ese DNI ya pertenece a otra cuenta de postulante.']);
        }

        $postulante->forceFill([$solicitud->campo => $nuevo])->save();

        if ($solicitud->campo === 'nombres') {
            $postulante->user->forceFill(['name' => $nuevo])->save();
        }

        $this->auditor->registrar('identidad.corregida', $postulante, [
            'campo' => $solicitud->campo,
            'solicitud_id' => $solicitud->id,
            'resultado' => EstadoSolicitud::Aprobada->value,
        ], actor: $revisor);
    }
}
