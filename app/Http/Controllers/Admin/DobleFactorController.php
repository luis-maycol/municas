<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Usuarios\RestablecerDobleFactor;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * El Súper Admin restablece el doble factor de un administrador RRHH de cualquier
 * municipalidad o de otro Súper Admin (FR-014a). La ruta va en `contexto.global`, así que
 * `{user}` se resuelve sin aislamiento; la Policy limita los roles y rechaza el propio (403).
 */
class DobleFactorController extends Controller
{
    public function store(Request $request, User $user, RestablecerDobleFactor $restablecer): RedirectResponse
    {
        Gate::authorize('restablecerDobleFactor', $user);

        /** @var User $actor */
        $actor = $request->user();
        $restablecer->ejecutar($user, $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se restableció el doble factor de {$user->name}. Deberá configurarlo de nuevo al iniciar sesión."]);

        return back();
    }
}
