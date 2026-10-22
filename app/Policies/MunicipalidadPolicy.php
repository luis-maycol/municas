<?php

namespace App\Policies;

use App\Contracts\ConvocatoriasPublicadasDeLaMunicipalidad;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * La municipalidad es el tenant: solo el Súper Admin la administra (FR-001, FR-003).
 */
class MunicipalidadPolicy
{
    public function __construct(
        private readonly ConvocatoriasPublicadasDeLaMunicipalidad $convocatoriasPublicadas,
    ) {}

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
     * El identificador corto no se corrige si ya hay convocatorias publicadas (FR-002c).
     */
    public function corregirIdentificador(User $user, Municipalidad $municipalidad): bool
    {
        return $user->esSuperAdmin() && ! $this->convocatoriasPublicadas->existe($municipalidad);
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
