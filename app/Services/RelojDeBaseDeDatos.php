<?php

namespace App\Services;

use Carbon\CarbonImmutable;
use Illuminate\Contracts\Database\Query\Expression as ExpressionContract;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Único lugar con SQL de hora (Principio II, Regla 2): todo vencimiento se decide con el
 * `CURRENT_TIMESTAMP(6)` del Primary y nunca con el `now()` de PHP. La conexión usa
 * `timezone => '+00:00'`, así que el valor leído es UTC.
 */
class RelojDeBaseDeDatos
{
    /**
     * Lee la hora de la conexión de escritura (Primary), nunca de la réplica.
     */
    public function ahora(): CarbonImmutable
    {
        $fila = DB::selectOne('SELECT CURRENT_TIMESTAMP(6) AS ahora', [], false);

        return CarbonImmutable::parse((string) $fila->ahora, 'UTC');
    }

    /**
     * Expresión para comparar una columna con la hora de la BD dentro de la propia consulta,
     * p. ej. `where('vence_en', '>', $reloj->expresionAhora())`.
     */
    public function expresionAhora(): ExpressionContract
    {
        return new Expression('CURRENT_TIMESTAMP(6)');
    }
}
