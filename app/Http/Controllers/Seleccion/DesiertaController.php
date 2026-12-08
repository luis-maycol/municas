<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\DeclararDesierta;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\DeclararDesiertaRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Declaración de convocatoria desierta (FR-036, R-110): solo RRHH, con motivo. Publica el
 * comunicado de sistema `Desierta` en la misma transacción.
 */
class DesiertaController extends Controller
{
    public function store(DeclararDesiertaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, DeclararDesierta $declarar): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $declarar->ejecutar($convocatoria, $request->motivo(), $request->version(), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'La convocatoria quedó desierta y se publicó el comunicado.']);

        return to_route('seleccion.evaluacion.index', [$municipalidad, $convocatoria]);
    }
}
