<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\RegistrarProrroga;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\RegistrarProrrogaRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Prórroga y reapertura de la postulación (FR-022 a FR-024). La autoriza la Policy de la
 * convocatoria; las reglas de tiempo las decide la BD en `RegistrarProrroga`.
 */
class ProrrogaController extends Controller
{
    public function store(RegistrarProrrogaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RegistrarProrroga $registrar): RedirectResponse
    {
        $cierreNuevo = $request->cierreNuevo();
        $sustento = $request->sustento();

        if ($cierreNuevo === null || $sustento === null) {
            throw ValidationException::withMessages(['documento_id' => RegistrarProrrogaRequest::SIN_SUSTENTO]);
        }

        $prorroga = $registrar->ejecutar($convocatoria, $cierreNuevo, $request->motivo(), $sustento, $request->posteriores(), $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => $prorroga->reapertura
            ? 'Se reabrió la postulación y se publicó el comunicado.'
            : 'Se registró la prórroga y se publicó el comunicado.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
