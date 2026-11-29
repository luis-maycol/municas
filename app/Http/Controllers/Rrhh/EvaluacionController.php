<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\GuardarEvaluacion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\GuardarEvaluacionRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Configuración de la evaluación de una convocatoria (FR-011, FR-012).
 */
class EvaluacionController extends Controller
{
    public function update(GuardarEvaluacionRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarEvaluacion $guardar): RedirectResponse
    {
        $guardar->ejecutar($convocatoria, $request->etapas(), $request->bonificaciones(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó la configuración de la evaluación.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
