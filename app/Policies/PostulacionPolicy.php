<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;

/**
 * Panel de selección (FR-029 a FR-033, R-90). Antes del cierre, RRHH solo ve el conteo; desde el
 * cierre, RRHH y los miembros vigentes del comité de esa convocatoria ven la lista, los
 * expedientes y la exportación. «Ya cerró» lo decide la BD en el Primary, no el estado guardado.
 * Una convocatoria de otra municipalidad ya respondió 404 por el Global Scope; aquí se vuelve a
 * comparar el `tenant_id` (Regla 1). No hay ninguna escritura: el personal no modifica un
 * expediente (FR-031).
 */
class PostulacionPolicy
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    public function verConteo(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esRrhhDe($user, $convocatoria) || $this->verLista($user, $convocatoria);
    }

    public function verLista(User $user, Convocatoria $convocatoria): bool
    {
        return ($this->esRrhhDe($user, $convocatoria) || $this->esDelComite($user, $convocatoria))
            && $this->yaCerro($convocatoria);
    }

    public function verExpediente(User $user, Postulacion $postulacion): bool
    {
        return $user->tenant_id === $postulacion->tenant_id
            && $this->verLista($user, $postulacion->convocatoria);
    }

    public function exportar(User $user, Convocatoria $convocatoria): bool
    {
        return $this->verLista($user, $convocatoria);
    }

    private function esRrhhDe(User $user, Convocatoria $convocatoria): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $convocatoria->tenant_id;
    }

    private function esDelComite(User $user, Convocatoria $convocatoria): bool
    {
        return $user->rol === Rol::Evaluador
            && $user->tenant_id === $convocatoria->tenant_id
            && $convocatoria->miembrosComite()->where('user_id', $user->id)->whereNull('reemplazado_en')->useWritePdo()->exists();
    }

    private function yaCerro(Convocatoria $convocatoria): bool
    {
        return Convocatoria::query()
            ->whereKey($convocatoria->id)
            ->where('postulacion_cierre_en', '<=', $this->reloj->expresionAhora())
            ->useWritePdo()
            ->exists();
    }
}
