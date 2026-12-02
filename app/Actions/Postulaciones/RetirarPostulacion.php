<?php

namespace App\Actions\Postulaciones;

use App\Enums\EstadoPostulacion;
use App\Models\Postulacion;
use App\Services\Auditor;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Validation\ValidationException;

/**
 * Retira la postulación enviada (FR-010, FR-035, R-85): queda «Retirada» y sin efecto para la
 * evaluación, con la hora de la BD, y sube `revision` para que un reenvío sin cambios sea una
 * revisión nueva. La versión vigente no cambia: los PDF ya emitidos siguen igual (FR-026).
 *
 * Corre en una transacción `READ COMMITTED` que bloquea solo la fila de la postulación (nunca la
 * convocatoria). La guarda de plazo es la de `GuardarBorrador::subirRevision()`, en el propio
 * `UPDATE`, con la hora del Primary. No exige municipalidad activa: retirarse es siempre posible
 * hasta el cierre, aunque la municipalidad esté suspendida.
 */
class RetirarPostulacion
{
    public function __construct(
        private readonly GuardarBorrador $guardar,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
    ) {}

    /**
     * @throws ValidationException en `estado` (no está enviada) o en `plazo`
     */
    public function ejecutar(Postulacion $postulacion): Postulacion
    {
        return ConfirmarPostulacion::enLecturaConfirmada(function () use ($postulacion): Postulacion {
            $bloqueada = Postulacion::query()->useWritePdo()->whereKey($postulacion->id)->lockForUpdate()->firstOrFail();

            if ($bloqueada->estado !== EstadoPostulacion::Enviada) {
                throw ValidationException::withMessages(['estado' => match ($bloqueada->estado) {
                    EstadoPostulacion::Retirada => 'Tu postulación ya está retirada.',
                    default => 'Solo se puede retirar una postulación que ya fue enviada.',
                }]);
            }

            $this->guardar->subirRevision($bloqueada, null, [
                'estado' => EstadoPostulacion::Retirada->value,
                'retirada_en' => $this->reloj->expresionAhora(),
            ]);

            $this->auditor->registrar('postulacion.retirada', $bloqueada, [
                'codigo' => $bloqueada->codigo,
                'numero' => $bloqueada->ultima_version,
            ]);

            return Postulacion::query()->useWritePdo()->findOrFail($bloqueada->id);
        });
    }
}
