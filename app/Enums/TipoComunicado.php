<?php

namespace App\Enums;

/**
 * Tipo de comunicado de una convocatoria (FR-025, FR-026). Los cuatro últimos solo los publica
 * el sistema, como parte de la acción que los origina (cambio de cronograma, prórroga,
 * cancelación y declaración de desierta de la 006).
 */
enum TipoComunicado: string
{
    case Comunicado = 'comunicado';
    case FeDeErratas = 'fe_de_erratas';
    case CambioCronograma = 'cambio_cronograma';
    case Prorroga = 'prorroga';
    case Cancelacion = 'cancelacion';
    case Desierta = 'desierta';

    public function etiqueta(): string
    {
        return match ($this) {
            self::Comunicado => 'Comunicado',
            self::FeDeErratas => 'Fe de erratas',
            self::CambioCronograma => 'Cambio de cronograma',
            self::Prorroga => 'Prórroga',
            self::Cancelacion => 'Cancelación',
            self::Desierta => 'Convocatoria desierta',
        };
    }

    public function esDelSistema(): bool
    {
        return in_array($this, [self::CambioCronograma, self::Prorroga, self::Cancelacion, self::Desierta], true);
    }
}
