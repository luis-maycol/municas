<?php

namespace App\Enums;

/**
 * Qué acepta el postulante al enviar (FR-019 a FR-021, R-89): una declaración jurada de ley, un
 * formato de la convocatoria o el consentimiento para el tratamiento de sus datos.
 */
enum TipoAceptacion: string
{
    case DeclaracionLey = 'declaracion_ley';
    case FormatoConvocatoria = 'formato_convocatoria';
    case ConsentimientoDatos = 'consentimiento_datos';

    public function etiqueta(): string
    {
        return match ($this) {
            self::DeclaracionLey => 'Declaración jurada de ley',
            self::FormatoConvocatoria => 'Formato de la convocatoria',
            self::ConsentimientoDatos => 'Consentimiento de datos personales',
        };
    }
}
