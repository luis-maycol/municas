<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\GenerarActa;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\GenerarActaRequest;
use App\Jobs\GenerarActa as GenerarPdfDelActa;
use App\Models\Acta;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\User;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * Actas de resultados (FR-020, FR-022). Generarla es de RRHH; verla o descargarla, de RRHH y del
 * comité tras el cierre. El PDF nunca pasa por PHP: `show` redirige a una URL temporal. `{acta}`
 * se busca dentro de la convocatoria (`scopeBindings`) y con el Global Scope: una de otra
 * convocatoria o municipalidad responde 404.
 */
class ActaController extends Controller
{
    public function store(GenerarActaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GenerarActa $generar): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $acta = $generar->ejecutar($convocatoria, $request->etapa(), $actor);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Acta N.° {$acta->numero} generada. El PDF se está preparando."]);

        return to_route('seleccion.evaluacion.index', [$municipalidad, $convocatoria]);
    }

    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, Acta $acta, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        if ($acta->pdf_clave === null) {
            GenerarPdfDelActa::dispatch($acta->tenant_id, $acta->id);

            Inertia::flash('toast', ['type' => 'info', 'message' => 'Estamos preparando el acta. Se puede volver a intentar en unos segundos.']);

            return to_route('seleccion.evaluacion.index', [$municipalidad, $convocatoria]);
        }

        return redirect()->away($almacen->urlDeDescarga($acta->pdf_clave, "acta-{$acta->etapa->value}-{$convocatoria->codigo}-n{$acta->numero}"));
    }
}
