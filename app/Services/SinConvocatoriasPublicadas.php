<?php

namespace App\Services;

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Municipalidad;

/**
 * Adaptador por defecto del puerto: aún no existe la feature de convocatorias, así que
 * ninguna municipalidad tiene convocatorias publicadas.
 */
class SinConvocatoriasPublicadas implements ConvocatoriasPublicadasDeLaMunicipalidad
{
    public function existe(Municipalidad $municipalidad): bool
    {
        return false;
    }
}
