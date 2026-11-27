<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * Convocatorias del panel (FR-005, FR-038): solo las ve y escribe el RRHH de la misma
 * municipalidad. Una convocatoria de otra municipalidad ya respondió 404 por el Global Scope
 * antes de llegar aquí; la Policy vuelve a comparar el `tenant_id` (Regla 1). Los puestos,
 * requisitos, cronograma, evaluación, comité, documentos y comunicados se autorizan a través de
 * su convocatoria. El portal público no pasa por esta Policy (ADR-09).
 */
class ConvocatoriaPolicy
{
    public function viewAny(User $user, Municipalidad $municipalidad): bool
    {
        return $this->esRrhhDe($user, $municipalidad->id);
    }

    public function view(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esRrhhDe($user, $convocatoria->tenant_id);
    }

    public function create(User $user, Municipalidad $municipalidad): bool
    {
        return $this->esRrhhDe($user, $municipalidad->id);
    }

    public function update(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esRrhhDe($user, $convocatoria->tenant_id);
    }

    public function delete(User $user, Convocatoria $convocatoria): bool
    {
        return $this->esRrhhDe($user, $convocatoria->tenant_id);
    }

    private function esRrhhDe(User $user, int $tenantId): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $tenantId;
    }
}
