<?php

namespace App\Actions\Reclamos;

use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Enums\EstadoReclamo;
use App\Models\Convocatoria;
use App\Models\Reclamo;
use App\Models\User;
use App\Notifications\ReclamoResuelto;
use App\Services\Auditor;
use App\Services\CuentasDePostulantes;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Resuelve un reclamo como fundado o infundado, con su respuesta (FR-031, R-109). Dentro del
 * candado de `procesos_seleccion`: comité vigente y un `UPDATE` condicional sobre
 * `estado = 'presentado'`, así que solo una resolución gana. `resuelto_en` es la hora de la BD. La
 * auditoría guarda el código de la postulación y el estado, nunca el texto libre.
 */
class ResolverReclamo
{
    public const string YA_RESUELTO = 'Este reclamo ya se resolvió.';

    public function __construct(
        private readonly GuardaDeEvaluacion $guarda,
        private readonly RelojDeBaseDeDatos $reloj,
        private readonly Auditor $auditor,
        private readonly CuentasDePostulantes $cuentas,
    ) {}

    /**
     * @throws ValidationException con el motivo en `estado`
     */
    public function ejecutar(Reclamo $reclamo, EstadoReclamo $estado, string $respuesta, User $actor): Reclamo
    {
        abort_if($estado === EstadoReclamo::Presentado, 422);

        return DB::transaction(function () use ($reclamo, $estado, $respuesta, $actor): Reclamo {
            $convocatoria = Convocatoria::query()->useWritePdo()->findOrFail($reclamo->convocatoria_id);

            $this->guarda->bloquear($convocatoria);
            $this->guarda->comprobarComite($actor, $convocatoria);

            $afectadas = Reclamo::query()
                ->whereKey($reclamo->id)
                ->where('estado', EstadoReclamo::Presentado)
                ->update([
                    'estado' => $estado,
                    'respuesta' => $respuesta,
                    'resuelto_por' => $actor->id,
                    'resuelto_en' => $this->reloj->expresionAhora(),
                    'updated_at' => $this->reloj->expresionAhora(),
                ]);

            if ($afectadas === 0) {
                throw ValidationException::withMessages(['estado' => self::YA_RESUELTO]);
            }

            $resuelto = Reclamo::query()->with('postulacion')->useWritePdo()->findOrFail($reclamo->id);

            $this->auditor->registrar('reclamo.resuelto', $resuelto, [
                'codigo' => $resuelto->postulacion->codigo,
                'estado' => $estado->value,
            ]);

            $this->cuentas->cuentaDe($resuelto->postulacion)?->notify(new ReclamoResuelto($resuelto->tenant_id, $resuelto->postulacion_id, $resuelto->id));

            return $resuelto;
        });
    }
}
