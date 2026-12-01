<?php

namespace App\Http\Controllers\Postulacion;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Jobs\GenerarConstancia;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Services\AlmacenDeDocumentos;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Descarga de la constancia de una versión, solo para su dueño (FR-026, FR-028, R-88): una
 * redirección a la URL temporal `inline`, como los documentos de la 004 (T370). `{numero}` llega
 * como texto y se busca entre las versiones de la postulación del postulante en sesión. Si el PDF
 * todavía no existe, vuelve a la confirmación con el aviso y despacha otra vez el trabajo, que es
 * único por versión (no se duplica si ya hay uno en cola).
 */
class ConstanciaController extends Controller
{
    use ConPostulacionDelPostulante;

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, string $numero, AlmacenDeDocumentos $almacen): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        $version = $postulacion->versiones()->useWritePdo()->where('numero', (int) $numero)->first();

        abort_if($version === null, 404);

        if ($version->constancia_clave === null) {
            GenerarConstancia::dispatch($postulacion->tenant_id, $version->id);

            Inertia::flash('toast', ['type' => 'info', 'message' => 'Estamos preparando tu constancia. Vuelve a intentarlo en unos segundos.']);

            return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'confirmacion']);
        }

        return redirect()->away($almacen->urlDeDescarga($version->constancia_clave, "constancia-{$postulacion->codigo}-v{$version->numero}"));
    }
}
