<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Invitaciones\ReemplazarInvitacion;
use App\Enums\EstadoInvitacion;
use App\Http\Controllers\Controller;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * RRHH reemite una invitación de su municipalidad (FR-007). Mientras está pendiente no hay
 * usuario, así que la ruta va por invitación: el Global Scope resuelve `{invitacion}` y una
 * de otra municipalidad responde 404. Solo se reemite una `pendiente`, vigente o vencida.
 */
class InvitacionController extends Controller
{
    public function store(Municipalidad $municipalidad, Invitacion $invitacion, ReemplazarInvitacion $reemplazar): RedirectResponse
    {
        Gate::authorize('reemitir', $invitacion);

        if ($invitacion->estado !== EstadoInvitacion::Pendiente) {
            throw ValidationException::withMessages([
                'invitacion' => 'Solo se reemite una invitación pendiente: esta ya fue usada o reemplazada.',
            ]);
        }

        $reemplazar->ejecutar($municipalidad, $invitacion->email, $invitacion->nombre, $invitacion->rol);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se envió una nueva invitación a {$invitacion->email}."]);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }
}
