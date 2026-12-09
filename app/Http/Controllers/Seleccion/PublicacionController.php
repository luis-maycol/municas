<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\PublicarEtapa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\PublicarEtapaRequest;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Publicación de los resultados de una etapa (FR-024, FR-025): solo RRHH, con el acta firmada
 * vigente. Las comprobaciones de fondo (etapa completa, escaneo verificado, plazo) las hace
 * `PublicarEtapa` dentro del candado de la convocatoria y responde 422 con el motivo.
 */
class PublicacionController extends Controller
{
    public function store(PublicarEtapaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, PublicarEtapa $publicar): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $acta = $request->actaId() === null
            ? null
            : Acta::query()->where('convocatoria_id', $convocatoria->id)->useWritePdo()->find($request->actaId());

        $publicar->ejecutar($convocatoria, $request->etapa(), $acta, $actor, $request->reclamosInicio(), $request->reclamosFin());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Resultados publicados. Ya los puede ver cualquier persona.']);

        return to_route('seleccion.evaluacion.index', [$municipalidad, $convocatoria]);
    }
}
