<?php

namespace App\Actions\Postulantes;

use App\Enums\EstadoSolicitud;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\User;
use App\Notifications\ValidacionCorreccionIdentidad;
use App\Services\Auditor;
use Illuminate\Validation\ValidationException;

/**
 * El Súper Admin escribe al correo del postulante para validar la corrección que pidió antes
 * de resolverla (FR-010a). Se audita sin municipalidad: el postulante es una cuenta global.
 */
class PedirValidacionCorreccion
{
    public function __construct(private readonly Auditor $auditor) {}

    /**
     * @throws ValidationException si la solicitud ya fue resuelta
     */
    public function ejecutar(SolicitudCorreccionIdentidad $solicitud, string $consulta, User $revisor): void
    {
        if ($solicitud->estado !== EstadoSolicitud::Pendiente) {
            throw ValidationException::withMessages(['consulta' => 'La solicitud ya fue resuelta.']);
        }

        $solicitud->postulante->user->notify(new ValidacionCorreccionIdentidad(
            $solicitud->etiquetaDelCampo(),
            (string) $solicitud->valor_solicitado,
            $consulta,
        ));

        $this->auditor->registrar('identidad.validacion_enviada', $solicitud, ['campo' => $solicitud->campo], actor: $revisor);
    }
}
