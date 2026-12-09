<?php

namespace App\Policies;

use App\Enums\EstadoPostulacion;
use App\Models\Postulacion;
use App\Models\Reclamo;
use App\Models\User;

/**
 * Reclamos del postulante (FR-030, FR-037, R-112). Presentar y ver son solo del dueño de la
 * postulación con la cuenta activa; el personal resuelve con `EvaluacionPolicy::resolverReclamo`.
 * Una postulación o un reclamo de otra municipalidad ya respondió 404 por el Global Scope; aquí se
 * vuelve a comparar el `tenant_id` (Regla 1). Se consulta como
 * `Gate::allows('presentar', [Reclamo::class, $postulacion])`.
 */
class ReclamoPolicy
{
    public function presentar(User $user, Postulacion $postulacion): bool
    {
        return $this->esDuenio($user, $postulacion)
            && $postulacion->estado === EstadoPostulacion::Enviada
            && $postulacion->tenant_id === $postulacion->convocatoria->tenant_id;
    }

    public function ver(User $user, Reclamo $reclamo): bool
    {
        return $reclamo->tenant_id === $reclamo->postulacion->tenant_id
            && $this->esDuenio($user, $reclamo->postulacion);
    }

    private function esDuenio(User $user, Postulacion $postulacion): bool
    {
        return $user->esPostulante()
            && $user->desactivado_en === null
            && $user->anonimizado_en === null
            && $postulacion->postulante->user_id === $user->id;
    }
}
