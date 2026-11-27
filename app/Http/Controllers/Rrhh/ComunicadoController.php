<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\PublicarComunicado;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\PublicarComunicadoRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Comunicados y fe de erratas de una convocatoria (FR-025, FR-026). Solo se publican: no hay
 * rutas de edición ni de borrado, y la Policy y el modelo también lo impiden.
 */
class ComunicadoController extends Controller
{
    public function store(PublicarComunicadoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, PublicarComunicado $publicar): RedirectResponse
    {
        $publicar->ejecutar(
            $convocatoria,
            $request->tipo(),
            $request->string('titulo')->toString(),
            $request->string('texto')->toString(),
            $request->adjunto(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se publicó el comunicado en el detalle público de la convocatoria.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
