<?php

namespace App\Notifications;

use App\Enums\TipoAviso;
use App\Models\Convocatoria;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Aviso de la conclusión de la convocatoria (FR-005, R-121): el estado final («Finalizada» o
 * «Desierta»), sin ganadores, puntajes ni el motivo de la declaración de desierta.
 */
class ConvocatoriaConcluida extends AvisoAlPostulante
{
    public function __construct(int $tenantId, int $postulacionId, public readonly int $convocatoriaId)
    {
        parent::__construct($tenantId, $postulacionId);
    }

    public function tipo(): TipoAviso
    {
        return TipoAviso::ConvocatoriaConcluida;
    }

    public function referencia(): int
    {
        return $this->convocatoriaId;
    }

    protected function mensaje(): MailMessage
    {
        $convocatoria = $this->ejecutarEnSuContexto(fn (): Convocatoria => Convocatoria::query()
            ->useWritePdo()
            ->with('municipalidad')
            ->findOrFail($this->convocatoriaId));

        return $this->correo($convocatoria)
            ->line('Concluyó '.$this->deLaConvocatoria($convocatoria, $convocatoria->municipalidad).'.')
            ->line("Estado final: {$convocatoria->estado->etiqueta()}.")
            ->line('El detalle de la postulación está en «Mis postulaciones».')
            ->action('Ver mis postulaciones', route('postulante.postulaciones.index'));
    }
}
