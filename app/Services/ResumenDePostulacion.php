<?php

namespace App\Services;

use App\Enums\EstadoConvocatoria;
use App\Enums\EstadoMunicipalidad;
use App\Enums\EstadoPostulacion;
use Carbon\CarbonImmutable;

/**
 * Una fila de «Mis postulaciones» (FR-027, R-91): solo lo que muestra la lista. No lleva IDs de
 * la postulación ni de sus versiones, ni datos del expediente.
 */
final readonly class ResumenDePostulacion
{
    public function __construct(
        public string $codigo,
        public string $slug,
        public string $razonSocial,
        public EstadoMunicipalidad $estadoDeLaMunicipalidad,
        public int $convocatoriaId,
        public string $convocatoriaCodigo,
        public EstadoConvocatoria $estadoEfectivo,
        public ?CarbonImmutable $cierreEn,
        public string $puesto,
        public EstadoPostulacion $estado,
        public bool $cambiosSinEnviar,
        public ?CarbonImmutable $ultimoEnvioEn,
        public ?int $numeroVigente,
        public bool $constanciaLista,
        public int $sustentosRechazados,
        public ?ResultadoDeLaUltimaEtapa $resultado = null,
    ) {}

    /**
     * Forma de `postulaciones[]` (contracts/rutas-http.md); las fechas viajan en UTC ISO 8601.
     *
     * @return array<string, mixed>
     */
    public function aProps(): array
    {
        return [
            'codigo' => $this->codigo,
            'municipalidad' => [
                'slug' => $this->slug,
                'razon_social' => $this->razonSocial,
                'estado' => $this->estadoDeLaMunicipalidad->value,
            ],
            'convocatoria' => [
                'id' => $this->convocatoriaId,
                'codigo' => $this->convocatoriaCodigo,
                'estado_efectivo' => $this->estadoEfectivo->value,
                'estado_etiqueta' => $this->estadoEfectivo->etiqueta(),
                'postulacion_cierre_en' => $this->cierreEn?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            ],
            'puesto' => $this->puesto,
            'estado' => $this->estado->value,
            'cambios_sin_enviar' => $this->cambiosSinEnviar,
            'ultimo_envio_en' => $this->ultimoEnvioEn?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'version_vigente' => $this->numeroVigente === null
                ? null
                : ['numero' => $this->numeroVigente, 'constancia_lista' => $this->constanciaLista],
            'sustentos_rechazados' => $this->sustentosRechazados,
            'resultado' => $this->resultado?->aProps(),
        ];
    }
}
