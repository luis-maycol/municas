<?php

namespace App\Services;

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Convocatoria;
use App\Models\Municipalidad;

/**
 * Adaptador del puerto con la feature de convocatorias (FR-040, FR-002c de la 001): una
 * municipalidad tiene convocatorias publicadas si alguna tiene `publicada_en`, aunque después se
 * haya cancelado o finalizado: su slug ya forma parte de URLs públicas. Lee del Primary con el
 * `tenant_id` explícito; lo usa el Súper Admin, que trabaja en un contexto global declarado.
 */
class ConvocatoriasPublicadasEnLaBd implements ConvocatoriasPublicadasDeLaMunicipalidad
{
    public function existe(Municipalidad $municipalidad): bool
    {
        return Convocatoria::query()
            ->useWritePdo()
            ->where('tenant_id', $municipalidad->id)
            ->whereNotNull('publicada_en')
            ->exists();
    }
}
