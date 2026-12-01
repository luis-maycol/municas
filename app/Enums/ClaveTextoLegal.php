<?php

namespace App\Enums;

/**
 * Textos legales de la plataforma, versionados en `textos_legales` (FR-019, FR-020, R-89): las
 * cuatro declaraciones juradas de ley y el consentimiento de datos personales (Ley 29733).
 */
enum ClaveTextoLegal: string
{
    case DjImpedimento = 'dj_impedimento';
    case DjAntecedentes = 'dj_antecedentes';
    case DjVeracidad = 'dj_veracidad';
    case DjNepotismo = 'dj_nepotismo';
    case ConsentimientoDatos = 'consentimiento_datos';

    public function etiqueta(): string
    {
        return match ($this) {
            self::DjImpedimento => 'No tener impedimento para contratar con el Estado',
            self::DjAntecedentes => 'No tener antecedentes penales ni judiciales',
            self::DjVeracidad => 'Veracidad de la información y de los documentos',
            self::DjNepotismo => 'Ausencia de nepotismo',
            self::ConsentimientoDatos => 'Tratamiento de datos personales',
        };
    }
}
