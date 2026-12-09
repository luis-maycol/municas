<?php

namespace App\Notifications;

use App\Enums\TipoAviso;
use App\Models\Publicacion;
use App\Services\CronogramaDeLima;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Aviso de resultados publicados o vueltos a publicar (FR-002, FR-003, R-120, R-121): la etapa,
 * «Actualizado» si es una nueva publicación y, si hay plazo de reclamos, su inicio y su fin con el
 * mismo cálculo de la pantalla del postulante (R-130).
 * Nunca el resultado, los puntajes ni las observaciones: están en la página con sesión.
 */
class ResultadosPublicados extends AvisoAlPostulante
{
    public function __construct(int $tenantId, int $postulacionId, public readonly int $publicacionId)
    {
        parent::__construct($tenantId, $postulacionId);
    }

    public function tipo(): TipoAviso
    {
        return TipoAviso::ResultadosPublicados;
    }

    public function referencia(): int
    {
        return $this->publicacionId;
    }

    protected function mensaje(): MailMessage
    {
        $publicacion = $this->ejecutarEnSuContexto(fn (): Publicacion => Publicacion::query()
            ->useWritePdo()
            ->with(['convocatoria', 'municipalidad'])
            ->findOrFail($this->publicacionId));
        $convocatoria = $publicacion->convocatoria;
        $etapa = $publicacion->etapa->etiqueta();
        $deLaConvocatoria = $this->deLaConvocatoria($convocatoria, $publicacion->municipalidad);

        $correo = $this->correo($convocatoria)->line($publicacion->numero > 1
            ? "Actualizado: se publicaron de nuevo, con correcciones, los resultados de la etapa «{$etapa}» de {$deLaConvocatoria}."
            : "Se publicaron los resultados de la etapa «{$etapa}» de {$deLaConvocatoria}.");

        // Mismo cálculo y formato que la pantalla del postulante, en trato neutro (FR-012, R-130).
        if ($publicacion->reclamos_inicio_en !== null && $publicacion->reclamos_fin_en !== null) {
            $correo->line(app(CronogramaDeLima::class)->plazoParaReclamar($publicacion->reclamos_inicio_en, $publicacion->reclamos_fin_en).'.');
        }

        return $correo->action('Ver mis resultados', route('postulacion.resultados.show', [$publicacion->municipalidad->slug, $convocatoria->id]));
    }
}
