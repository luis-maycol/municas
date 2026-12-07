<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\RelojDeBaseDeDatos;

/**
 * Evaluación, resultados y reclamos (FR-001, FR-037, R-112). Evalúan y resuelven reclamos los
 * miembros vigentes del comité de esa convocatoria, con cualquier rol del personal (un RRHH
 * miembro sí; uno que no es miembro, no); RRHH gestiona actas, publicación, conclusión y
 * desierta; el avance lo ven RRHH y el comité. Nada de esto existe antes del cierre de la
 * postulación, y «ya cerró» y «sigue vigente» los decide la BD en el Primary, no el estado
 * guardado. Una convocatoria de otra municipalidad ya respondió 404 por el Global Scope; aquí se
 * vuelve a comparar el `tenant_id` (Regla 1). El Súper Admin y los postulantes no pasan.
 *
 * Las habilidades se consultan como `Gate::allows('evaluar', [Evaluacion::class, $convocatoria])`.
 */
class EvaluacionPolicy
{
    public function __construct(private readonly RelojDeBaseDeDatos $reloj) {}

    public function evaluar(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esDelComite($user, $convocatoria) && $this->yaCerro($convocatoria);
    }

    public function resolverReclamo(User $user, Reclamo $reclamo): bool
    {
        return $user->tenant_id === $reclamo->tenant_id
            && $this->esDelComiteDe($user, $reclamo->convocatoria_id);
    }

    public function gestionar(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esRrhhDe($user, $convocatoria);
    }

    public function verAvance(User $user, Convocatoria $convocatoria): bool
    {
        return ($this->esRrhhDe($user, $convocatoria) || $this->esDelComite($user, $convocatoria))
            && $this->yaCerro($convocatoria);
    }

    private function esRrhhDe(User $user, Convocatoria $convocatoria): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $convocatoria->tenant_id;
    }

    private function esDelComite(User $user, Convocatoria $convocatoria): bool
    {
        return $user->tenant_id === $convocatoria->tenant_id
            && $this->esDelComiteDe($user, $convocatoria->id);
    }

    private function esDelComiteDe(User $user, int $convocatoriaId): bool
    {
        return $user->rol->esPersonal()
            && $user->tenant_id !== null
            && Convocatoria::query()
                ->whereKey($convocatoriaId)
                ->whereHas('miembrosComite', fn ($miembros) => $miembros->where('user_id', $user->id)->whereNull('reemplazado_en'))
                ->useWritePdo()
                ->exists();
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
