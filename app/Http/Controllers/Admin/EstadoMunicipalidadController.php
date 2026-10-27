<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Municipalidades\DarDeBajaMunicipalidad;
use App\Actions\Municipalidades\ReactivarMunicipalidad;
use App\Actions\Municipalidades\SuspenderMunicipalidad;
use App\Http\Controllers\Controller;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * El Súper Admin suspende, reactiva o da de baja una municipalidad (FR-003, FR-004b). Cada
 * acción valida la transición y la audita; una transición inválida vuelve con el error en
 * `estado`.
 */
class EstadoMunicipalidadController extends Controller
{
    public function suspender(Municipalidad $municipalidad, SuspenderMunicipalidad $suspender): RedirectResponse
    {
        Gate::authorize('suspender', $municipalidad);

        $suspender->ejecutar($municipalidad);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$municipalidad->razon_social} quedó suspendida: su personal solo puede consultar."]);

        return back();
    }

    public function reactivar(Municipalidad $municipalidad, ReactivarMunicipalidad $reactivar): RedirectResponse
    {
        Gate::authorize('reactivar', $municipalidad);

        $reactivar->ejecutar($municipalidad);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$municipalidad->razon_social} está activa de nuevo."]);

        return back();
    }

    public function darDeBaja(Municipalidad $municipalidad, DarDeBajaMunicipalidad $darDeBaja): RedirectResponse
    {
        Gate::authorize('darDeBaja', $municipalidad);

        $darDeBaja->ejecutar($municipalidad);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$municipalidad->razon_social} quedó de baja. Su historial se conserva."]);

        return back();
    }
}
