<?php

namespace App\Services;

use App\Enums\EstadoPostulacion;
use App\Models\Postulacion;
use App\Models\Postulante;

/**
 * Lector de las postulaciones de un postulante entre municipalidades (ADR-10, R-91): el único
 * llamador nuevo de `sinAislamiento()` de la feature 005. Todo lo que devuelve de un postulante
 * filtra por su `postulante_id` y se lee del Primary. Por ahora solo `estadoEn()`, para el botón
 * del portal (T404); T426 agrega «Mis postulaciones» y los puertos de la 001 y la 002.
 */
class PostulacionesDelPostulante
{
    public function __construct(private readonly MunicipalidadActual $municipalidadActual) {}

    /**
     * Estado de la postulación del postulante en esa convocatoria, o nulo si no tiene. El portal
     * no fija la municipalidad (R-70), así que una consulta directa fallaría cerrada (R-91).
     */
    public function estadoEn(int $convocatoriaId, Postulante $postulante): ?EstadoPostulacion
    {
        return $this->municipalidadActual->sinAislamiento(fn (): ?EstadoPostulacion => Postulacion::query()
            ->useWritePdo()
            ->where('convocatoria_id', $convocatoriaId)
            ->where('postulante_id', $postulante->id)
            ->first(['id', 'estado'])
            ?->estado);
    }
}
