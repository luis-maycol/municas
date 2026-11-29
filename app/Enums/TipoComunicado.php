<?php

namespace App\Enums;

/**
 * Tipo de comunicado de una convocatoria (FR-025, FR-026). Los tres últimos solo los publica
 * el sistema, como parte de la acción que los origina (cambio de cronograma, prórroga y
 * cancelación).
 */
enum TipoComunicado: string
{
    case Comunicado = 'comunicado';
    case FeDeErratas = 'fe_de_erratas';
    case CambioCronograma = 'cambio_cronograma';
    case Prorroga = 'prorroga';
    case Cancelacion = 'cancelacion';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Comunicado => 'Comunicado',
            self::FeDeErratas => 'Fe de erratas',
            self::CambioCronograma => 'Cambio de cronograma',
            self::Prorroga => 'Prórroga',
            self::Cancelacion => 'Cancelación',
        };
    }

    public function esDelSistema(): bool
    {
        return in_array($this, [self::CambioCronograma, self::Prorroga, self::Cancelacion], true);
    }
}
