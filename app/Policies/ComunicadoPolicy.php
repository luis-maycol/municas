<?php

namespace App\Policies;

use App\Models\Comunicado;
use App\Models\User;

/**
 * Los comunicados son inmutables (FR-025): nadie los edita ni los borra. Se publican a través
 * de la convocatoria (ConvocatoriaPolicy::update).
 */
class ComunicadoPolicy
{
    public function update(User $user, Comunicado $comunicado): bool
    {
        return false;
    }

    public function delete(User $user, Comunicado $comunicado): bool
    {
        return false;
    }
}
