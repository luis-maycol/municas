<?php

namespace App\Contracts;

use App\Models\Postulante;

/**
 * Puerto que responde si el postulante tiene una postulación enviada en una convocatoria aún
 * abierta. Mientras la tenga, su identidad no puede corregirse (FR-010c, R-09).
 */
interface PostulacionesAbiertasDelPostulante
{
    public function existe(Postulante $postulante): bool;
}
