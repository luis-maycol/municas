<?php

namespace App\Notifications;

use App\Enums\TipoAviso;
use App\Models\Reclamo;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Aviso de un reclamo resuelto (FR-004, R-121): su número, la etapa y el sentido («fundado» o
 * «infundado»). Nunca el texto del reclamo ni la respuesta: se leen en la página con sesión.
 */
class ReclamoResuelto extends AvisoAlPostulante
{
    public function __construct(int $tenantId, int $postulacionId, public readonly int $reclamoId)
    {
        parent::__construct($tenantId, $postulacionId);
    }

    public function tipo(): TipoAviso
    {
        return TipoAviso::ReclamoResuelto;
    }

    public function referencia(): int
    {
        return $this->reclamoId;
    }

    protected function mensaje(): MailMessage
    {
        $reclamo = $this->ejecutarEnSuContexto(fn (): Reclamo => Reclamo::query()
            ->useWritePdo()
            ->with(['convocatoria', 'municipalidad', 'publicacion'])
            ->findOrFail($this->reclamoId));
        $convocatoria = $reclamo->convocatoria;

        return $this->correo($convocatoria)
            ->line("Se resolvió el {$reclamo->numeroVisible()} sobre los resultados de la etapa «{$reclamo->publicacion->etapa->etiqueta()}» de ".$this->deLaConvocatoria($convocatoria, $reclamo->municipalidad).'.')
            ->line("El reclamo se declaró {$reclamo->estado->value}.")
            ->line('La respuesta del comité está en la página de resultados de la convocatoria.')
            ->action('Ver la respuesta', route('postulacion.resultados.show', [$reclamo->municipalidad->slug, $convocatoria->id]));
    }
}
