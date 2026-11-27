<?php

namespace App\Actions\Municipalidades;

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Municipalidad;
use App\Services\Auditor;
use App\Services\CatalogoDeConvocatorias;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Corrige el identificador corto (slug) de una municipalidad mientras no tenga convocatorias
 * publicadas, porque el slug ya forma parte de URLs públicas (FR-002c, R-09). El formato y
 * la unicidad los valida el FormRequest.
 */
class CorregirIdentificadorCorto
{
    public function __construct(
        private readonly ConvocatoriasPublicadasDeLaMunicipalidad $convocatoriasPublicadas,
        private readonly Auditor $auditor,
        private readonly CatalogoDeConvocatorias $catalogo,
    ) {}

    /**
     * @throws ValidationException si la municipalidad ya tiene convocatorias publicadas
     */
    public function ejecutar(Municipalidad $municipalidad, string $slug): Municipalidad
    {
        if ($this->convocatoriasPublicadas->existe($municipalidad)) {
            throw ValidationException::withMessages([
                'slug' => 'El identificador corto ya no se puede cambiar: la municipalidad tiene convocatorias publicadas.',
            ]);
        }

        return DB::transaction(function () use ($municipalidad, $slug): Municipalidad {
            $anterior = $municipalidad->slug;

            $municipalidad->forceFill(['slug' => $slug])->save();

            $this->auditor->registrar('municipalidad.slug_corregido', $municipalidad, [
                'antes' => $anterior,
                'despues' => $slug,
            ]);

            // El slug forma parte de las URL del portal (FR-034).
            $this->catalogo->invalidarMunicipalidad($municipalidad);

            return $municipalidad;
        });
    }
}
