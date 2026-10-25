<?php

namespace App\Services;

use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Models\Postulante;

/**
 * Adaptador por defecto del puerto: aún no existe la feature de postulaciones, así que
 * ningún postulante tiene postulaciones abiertas.
 */
class SinPostulaciones implements PostulacionesAbiertasDelPostulante
{
    public function existe(Postulante $postulante): bool
    {
        return false;
    }
}
