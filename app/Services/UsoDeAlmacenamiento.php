<?php

namespace App\Services;

use App\Enums\EstadoDocumento;
use App\Enums\EstadoSustento;
use App\Models\Municipalidad;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Cache;

/**
 * Almacenamiento que ocupa cada municipalidad en el bucket (FR-017, FR-017a, R-92): los sustentos
 * verificados no borrados, los documentos verificados de sus convocatorias y las constancias
 * (`constancia_bytes`). Se suma al leer, sin un contador que se actualice en el pico. Lo usan
 * `MetricasDeUso` (Súper Admin y «Mi plan») y el aviso del panel de RRHH.
 *
 * Nunca bloquea al postulante: ni la subida ni el envío lo consultan. Solo `aviso()` guarda en
 * caché los bytes de la municipalidad (un agregado sin datos personales, R-93) durante
 * `aviso_almacenamiento_cache_segundos`, y los compara en cada llamada con el plan actual.
 */
class UsoDeAlmacenamiento
{
    private const int BYTES_POR_MB = 1048576;

    public function bytes(Municipalidad $municipalidad): int
    {
        return $this->porMunicipalidades(new Collection([$municipalidad]))[$municipalidad->id];
    }

    /**
     * Bytes de cada municipalidad, con una consulta por tipo de archivo.
     *
     * @param  Collection<int, Municipalidad>  $municipalidades
     * @return array<int, int>
     */
    public function porMunicipalidades(Collection $municipalidades): array
    {
        if ($municipalidades->isEmpty()) {
            return [];
        }

        $municipalidades->loadSum(['sustentos as bytes_de_sustentos' => function (Builder|Relation $sustentos): void {
            $sustentos->where('estado', EstadoSustento::Verificado)->whereNull('borrado_en');
        }], 'tamano_bytes');
        $municipalidades->loadSum(['documentosDeConvocatoria as bytes_de_documentos' => function (Builder|Relation $documentos): void {
            $documentos->where('estado', EstadoDocumento::Verificado);
        }], 'tamano_bytes');
        $municipalidades->loadSum('versionesDePostulacion as bytes_de_constancias', 'constancia_bytes');

        $bytes = [];

        foreach ($municipalidades as $municipalidad) {
            $bytes[$municipalidad->id] = (int) $municipalidad->getAttribute('bytes_de_sustentos')
                + (int) $municipalidad->getAttribute('bytes_de_documentos')
                + (int) $municipalidad->getAttribute('bytes_de_constancias');
        }

        return $bytes;
    }

    /**
     * El umbral de `aviso_almacenamiento` (80 o 100 %) que ya alcanzó la municipalidad con su plan
     * actual, o nulo. Los bytes salen de la caché; el límite, siempre del plan vigente.
     */
    public function aviso(Municipalidad $municipalidad): ?int
    {
        $bytes = (int) Cache::remember(
            "municas:uso-almacenamiento:{$municipalidad->id}",
            (int) config('municas.aviso_almacenamiento_cache_segundos'),
            fn (): int => $this->bytes($municipalidad),
        );
        $limite = (int) $municipalidad->plan()->value('max_almacenamiento_mb') * self::BYTES_POR_MB;

        if ($limite <= 0) {
            return null;
        }

        $umbrales = array_map('intval', (array) config('municas.aviso_almacenamiento'));
        rsort($umbrales);

        foreach ($umbrales as $umbral) {
            if ($bytes * 100 >= $limite * $umbral) {
                return $umbral;
            }
        }

        return null;
    }
}
