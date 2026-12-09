<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\ConcluirConvocatoria;
use App\Enums\EstadoConvocatoria;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\ConcluirConvocatoriaRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Conclusión de la convocatoria (FR-035, R-110): solo RRHH. `ConcluirConvocatoria` decide si queda
 * finalizada (hay ganador) o desierta y responde 422 con el motivo si todavía no se puede.
 */
class ConclusionController extends Controller
{
    public function store(ConcluirConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ConcluirConvocatoria $concluir): RedirectResponse
    {
        $actor = $request->user();
        abort_unless($actor instanceof User, 403);

        $estado = $concluir->ejecutar($convocatoria, $request->version(), $actor);

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => $estado === EstadoConvocatoria::Finalizada
                ? 'La convocatoria quedó finalizada.'
                : 'La convocatoria quedó desierta: ningún puesto tiene ganador.',
        ]);

        return to_route('seleccion.evaluacion.index', [$municipalidad, $convocatoria]);
    }
}
