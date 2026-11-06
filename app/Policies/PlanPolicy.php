<?php

namespace App\Policies;

use App\Models\Plan;
use App\Models\User;

/**
 * Los planes son globales: solo el Súper Admin los consulta y administra.
 */
class PlanPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function view(User $user, Plan $plan): bool
    {
        return $user->esSuperAdmin();
    }

    public function create(User $user): bool
    {
        return $user->esSuperAdmin();
    }

    public function update(User $user, Plan $plan): bool
    {
        return $user->esSuperAdmin();
    }

    /**
     * Solo el Súper Admin; que el plan no esté en uso lo comprueba `EliminarPlan` (FR-004).
     */
    public function delete(User $user, Plan $plan): bool
    {
        return $user->esSuperAdmin();
    }
}
