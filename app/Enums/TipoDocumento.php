<?php

namespace App\Enums;

/**
 * Tipo de un documento PDF de la convocatoria (FR-015, FR-023, FR-025, FR-027).
 */
enum TipoDocumento: string
{
    case Bases = 'bases';
    case FormatoDeclaracion = 'formato_declaracion';
    case SustentoProrroga = 'sustento_prorroga';
    case SustentoCancelacion = 'sustento_cancelacion';
    case AdjuntoComunicado = 'adjunto_comunicado';
    case ActaFirmada = 'acta_firmada';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Bases => 'Bases',
            self::FormatoDeclaracion => 'Formato de declaración jurada',
            self::SustentoProrroga => 'Sustento de prórroga',
            self::SustentoCancelacion => 'Sustento de cancelación',
            self::AdjuntoComunicado => 'Adjunto de comunicado',
            self::ActaFirmada => 'Acta firmada',
        };
    }
}
