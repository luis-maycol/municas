<?php

namespace App\Actions\Convocatorias;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use Illuminate\Validation\ValidationException;

/**
 * Guarda de tiempo y de concurrencia de R-66: la primera sentencia de cada acción que cambia
 * una convocatoria es un `UPDATE` condicional que sube `version` solo si, en la BD, la versión
 * es la que leyó el formulario y el estado permite el cambio. Nunca `lockForUpdate()` sobre
 * la convocatoria (Principio II): la fila queda bloqueada por el propio `UPDATE` hasta el
 * commit. Si no actualiza ninguna fila, relee y explica el motivo en `version` (422).
 */
class GuardaDeConvocatoria
{
    public const string CAMBIO_CONCURRENTE = 'Otra persona cambió esta convocatoria mientras se editaba. Hay que recargar la página para ver los valores actuales.';

    public const string NO_EDITABLE = 'La convocatoria ya no se puede editar en su estado actual. Hay que recargar la página para ver su estado.';

    /**
     * Reserva la edición de un borrador. Debe llamarse dentro de la transacción de la acción.
     *
     * @throws ValidationException
     */
    public function paraEditar(Convocatoria $convocatoria, int $version): void
    {
        $actualizadas = Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('version', $version)
            ->where('estado', EstadoConvocatoria::Borrador)
            ->update(['version' => $version + 1]);

        if ($actualizadas === 0) {
            throw $this->rechazo($convocatoria, $version);
        }

        $convocatoria->forceFill(['version' => $version + 1])->syncOriginalAttribute('version');
    }

    /**
     * Relee del Primary para decir por qué la guarda no se cumplió.
     */
    private function rechazo(Convocatoria $convocatoria, int $version): ValidationException
    {
        $actual = Convocatoria::query()->useWritePdo()->whereKey($convocatoria->id)->first(['id', 'version']);

        return ValidationException::withMessages([
            'version' => $actual !== null && $actual->version !== $version ? self::CAMBIO_CONCURRENTE : self::NO_EDITABLE,
        ]);
    }
}
