<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\FijarDesempate;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\FijarDesempateRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Desempate de los resultados finales (FR-017): solo el comité vigente. `FijarDesempate` comprueba
 * con la calculadora que las postulaciones sigan empatadas y responde 422 si no.
 */
class DesempateController extends Controller
{
    public function update(FijarDesempateRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, FijarDesempate $fijar): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $fijar->ejecutar($usuario, $convocatoria, $request->puestoId(), $request->orden(), $request->justificacion(), $request->reclamoId());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos el desempate.']);

        return back();
    }
}
