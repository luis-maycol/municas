<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\CambiarEtapasPosteriores;
use App\Actions\Convocatorias\GuardarCronograma;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\CambiarEtapasPosterioresRequest;
use App\Http\Requests\Rrhh\GuardarCronogramaRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Cronograma de una convocatoria (FR-007 a FR-010) y, desde el inicio de la postulación, sus
 * etapas posteriores al cierre (FR-006a). Lo autoriza la Policy de la convocatoria.
 */
class CronogramaController extends Controller
{
    public function update(GuardarCronogramaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarCronograma $guardar): RedirectResponse
    {
        $guardar->ejecutar($convocatoria, $request->fechas(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó el cronograma.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function posteriores(CambiarEtapasPosterioresRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, CambiarEtapasPosteriores $cambiar): RedirectResponse
    {
        $cambiar->ejecutar($convocatoria, $request->posteriores(), $request->textoComunicado(), $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se cambiaron las etapas posteriores y se publicó el comunicado.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
