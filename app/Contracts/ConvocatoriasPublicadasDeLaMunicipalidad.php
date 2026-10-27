<?php

namespace App\Contracts;

use App\Models\Municipalidad;

/**
 * Puerto que responde si una municipalidad ya tiene convocatorias publicadas. Mientras ese
 * dato exista, su identificador corto no puede corregirse (FR-002c, R-09).
 */
interface ConvocatoriasPublicadasDeLaMunicipalidad
{
    public function existe(Municipalidad $municipalidad): bool;
}
