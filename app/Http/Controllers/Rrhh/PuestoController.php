<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\GuardarPuesto;
use App\Actions\Convocatorias\OrdenarPuestos;
use App\Actions\Convocatorias\QuitarPuesto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\CambioDeConvocatoriaRequest;
use App\Http\Requests\Rrhh\GuardarPuestoRequest;
use App\Http\Requests\Rrhh\OrdenarPuestosRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/**
 * Puestos de una convocatoria (FR-002, FR-003). `{puesto}` se resuelve dentro de su
 * convocatoria (`scopeBindings`) y con el Global Scope: un puesto de otra convocatoria o de
 * otra municipalidad responde 404. Se autorizan a través de la convocatoria.
 */
class PuestoController extends Controller
{
    public function store(GuardarPuestoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarPuesto $guardar): RedirectResponse
    {
        $guardar->ejecutar($convocatoria, null, $request->datos(), $request->requisitos(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se agregó el puesto.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function update(GuardarPuestoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Puesto $puesto, GuardarPuesto $guardar): RedirectResponse
    {
        $guardar->ejecutar($convocatoria, $puesto, $request->datos(), $request->requisitos(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se guardó el puesto {$puesto->cargo}."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function destroy(CambioDeConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Puesto $puesto, QuitarPuesto $quitar): RedirectResponse
    {
        $quitar->ejecutar($convocatoria, $puesto, $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se quitó el puesto {$puesto->cargo}."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function ordenar(OrdenarPuestosRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, OrdenarPuestos $ordenar): RedirectResponse
    {
        $ordenar->ejecutar($convocatoria, $request->ids(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardó el orden de los puestos.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }
}
