<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Invitaciones\ReemplazarInvitacion;
use App\Enums\EstadoInvitacion;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Reemisión de la invitación del administrador RRHH cuando el primero pierde su enlace
 * (FR-006, FR-007). Reutiliza el nombre y el correo de la última invitación RRHH.
 */
class InvitacionController extends Controller
{
    public function store(Municipalidad $municipalidad, ReemplazarInvitacion $reemplazar): RedirectResponse
    {
        Gate::authorize('create', [Invitacion::class, $municipalidad]);

        $anterior = Invitacion::query()
            ->where('tenant_id', $municipalidad->id)
            ->where('rol', Rol::Rrhh)
            ->latest('id')
            ->first();

        if ($anterior === null || $anterior->estado === EstadoInvitacion::Usada) {
            throw ValidationException::withMessages([
                'invitacion' => 'No hay una invitación de administrador por reemitir: la cuenta ya fue activada.',
            ]);
        }

        $reemplazar->ejecutar($municipalidad, $anterior->email, $anterior->nombre, Rol::Rrhh);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se envió una nueva invitación al administrador.']);

        return to_route('admin.municipalidades.show', $municipalidad);
    }
}
