<?php

namespace App\Http\Controllers\Seleccion;

use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Services\Auditor;
use App\Services\ExportadorDePostulaciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Exportación CSV de la lista de una convocatoria, completa o de un puesto (FR-032, FR-035,
 * R-90). Solo desde el cierre. Se audita antes de escribir el flujo y sin datos personales.
 */
class ExportacionController extends Controller
{
    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ExportadorDePostulaciones $exportador, Auditor $auditor): StreamedResponse
    {
        Gate::authorize('exportar', [Postulacion::class, $convocatoria]);

        $puesto = $request->filled('puesto')
            ? $convocatoria->puestos()->findOrFail($request->integer('puesto'))
            : null;

        $auditor->registrar('postulaciones.exportadas', $convocatoria, ['convocatoria' => $convocatoria->codigo, 'puesto_id' => $puesto?->id]);

        return $exportador->flujo($convocatoria, $puesto);
    }
}
