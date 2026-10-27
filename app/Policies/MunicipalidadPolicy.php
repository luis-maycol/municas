<?php

namespace App\Policies;

use App\Models\Municipalidad;
use App\Models\User;

/**
 * La municipalidad es el tenant: solo el Súper Admin la administra (FR-001, FR-003).
 */
class MunicipalidadPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function view(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function update(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }

    /**
     * Solo el Súper Admin corrige el identificador. Que haya convocatorias publicadas lo decide
     * `CorregirIdentificadorCorto`, que responde 422 con el motivo (FR-002c).
     */
    public function corregirIdentificador(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }

    public function suspender(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }

    public function reactivar(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }

    public function darDeBaja(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin();
    }
}
