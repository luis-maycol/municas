<?php

namespace App\Services;

use App\Enums\EtapaDeResultados;
use Carbon\CarbonImmutable;

/**
 * Resumen del resultado de la última etapa publicada de una postulación, para su fila de «Mis
 * postulaciones» (FR-027, R-111). El detalle y las observaciones se ven en la página de resultados.
 */
final readonly class ResultadoDeLaUltimaEtapa
{
    public function __construct(
        public EtapaDeResultados $etapa,
        public string $resultado,
        public bool $plazoAbierto,
        public ?CarbonImmutable $plazoFinEn,
        public bool $reclamoPendiente,
    ) {}

    /**
     * @return array{etapa: string, etapa_etiqueta: string, resultado: string, resultado_etiqueta: string, plazo_abierto: bool, plazo_fin_en: string|null, reclamo_pendiente: bool}
     */
    public function aProps(): array
    {
        return [
            'etapa' => $this->etapa->value,
            'etapa_etiqueta' => $this->etapa->etiqueta(),
            'resultado' => $this->resultado,
            'resultado_etiqueta' => $this->etapa->etiquetaDelResultado($this->resultado),
            'plazo_abierto' => $this->plazoAbierto,
            'plazo_fin_en' => $this->plazoFinEn?->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'reclamo_pendiente' => $this->reclamoPendiente,
        ];
    }
}
