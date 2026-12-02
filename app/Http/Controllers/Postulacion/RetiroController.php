<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\RetirarPostulacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\RetirarPostulacionRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Retiro de la postulación enviada (FR-010, FR-010a): hasta el cierre. Después del cierre responde
 * 422 en `plazo`; una postulación que no está enviada, 422 en `estado`.
 */
class RetiroController extends Controller
{
    use ConPostulacionDelPostulante;

    /**
     * @throws ValidationException
     */
    public function store(RetirarPostulacionRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RetirarPostulacion $retirar): RedirectResponse
    {
        $retirar->ejecutar($this->postulacionDe($request, $convocatoria));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Retiramos tu postulación. Puedes volver a enviarla hasta el cierre.']);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'revision']);
    }
}
