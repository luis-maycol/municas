<?php

namespace App\Policies;

use App\Enums\Rol;
use App\Models\Municipalidad;
use App\Models\User;

/**
 * La auditoría de una municipalidad la consulta su RRHH, solo para leer (FR-018, R-11). El
 * Global Scope ya limita las filas al tenant; la Policy vuelve a comparar `tenant_id`.
 */
class AuditoriaPolicy
{
    public function viewAny(User $user, Municipalidad $municipalidad): bool
    {
        return $user->rol === Rol::Rrhh && $user->tenant_id === $municipalidad->id;
    }
}
