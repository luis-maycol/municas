<?php

namespace App\Notifications;

use App\Enums\TipoAviso;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Aviso del primer envío confirmado de una postulación (FR-001, R-120, R-121): municipalidad,
 * convocatoria, puesto vigente y el código de la constancia. Una corrección o un reenvío tras
 * retirar no lo repiten (lo despacha solo la rama del primer envío de ConfirmarPostulacion).
 */
class PostulacionRecibida extends AvisoAlPostulante
{
    public function tipo(): TipoAviso
    {
        return TipoAviso::PostulacionRecibida;
    }

    public function referencia(): int
    {
        return $this->postulacionId;
    }

    protected function mensaje(): MailMessage
    {
        $postulacion = $this->postulacion();
        $convocatoria = $postulacion->convocatoria;
        $puesto = $postulacion->puestoVigente ?? $postulacion->puesto;

        return $this->correo($convocatoria)
            ->line("Se recibió la postulación a la convocatoria {$convocatoria->codigo}, «{$convocatoria->objeto}», de la {$postulacion->municipalidad->razon_social}.")
            ->line("Puesto: {$puesto->cargo}.")
            ->line("Código de la postulación: {$postulacion->codigoVisible()}. Es el mismo que figura en la constancia.")
            ->action('Ver mis postulaciones', route('postulante.postulaciones.index'));
    }
}
