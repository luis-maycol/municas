<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\GuardarComite;
use App\Actions\Convocatorias\ReemplazarMiembroComite;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\GuardarComiteRequest;
use App\Http\Requests\Rrhh\ReemplazarMiembroComiteRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Comité de selección (FR-013, FR-014): completo en borrador y reemplazo de un miembro después
 * de publicar. El portal nunca lo muestra.
 */
class ComiteController extends Controller
{
    public function update(GuardarComiteRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarComite $guardar): RedirectResponse
    {
        $guardar->ejecutar(
            $convocatoria,
            $request->miembros(),
            $request->string('resolucion_numero')->toString(),
            $request->string('resolucion_fecha')->toString(),
            $request->version(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó el comité de selección.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function reemplazar(ReemplazarMiembroComiteRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ReemplazarMiembroComite $reemplazar): RedirectResponse
    {
        $reemplazar->ejecutar(
            $convocatoria,
            $request->cargo(),
            $request->integer('user_id'),
            $request->string('resolucion_numero')->toString(),
            $request->string('resolucion_fecha')->toString(),
            $request->version(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se reemplazó al {$request->cargo()->etiqueta()} del comité."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
