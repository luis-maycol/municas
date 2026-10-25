<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Usuarios\RestablecerDobleFactor;
use App\Http\Controllers\Controller;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * RRHH restablece el doble factor de un evaluador o de otro RRHH de su municipalidad
 * (FR-014a). `{usuario}` se resuelve con el Global Scope: un usuario de otra municipalidad
 * responde 404; la Policy vuelve a comparar el `tenant_id` y rechaza el propio (403).
 */
class DobleFactorController extends Controller
{
    public function store(Request $request, Municipalidad $municipalidad, User $usuario, RestablecerDobleFactor $restablecer): RedirectResponse
    {
        Gate::authorize('restablecerDobleFactor', $usuario);

        /** @var User $actor */
        $actor = $request->user();
        $restablecer->ejecutar($usuario, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se restableció el doble factor de {$usuario->name}. Deberá configurarlo de nuevo al iniciar sesión."]);

        return to_route('rrhh.usuarios.index', $municipalidad);
    }
}
