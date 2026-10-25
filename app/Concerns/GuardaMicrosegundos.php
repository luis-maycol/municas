<?php

namespace App\Concerns;

use Illuminate\Database\Eloquent\Model;

/**
 * Formato de fecha con microsegundos para los modelos con columnas `datetime(6)` que se
 * asignan desde PHP: el formato por defecto las truncaría a segundos al guardar.
 *
 * @mixin Model
 */
trait GuardaMicrosegundos
{
    public function getDateFormat(): string
    {
        return 'Y-m-d H:i:s.u';
    }
}
