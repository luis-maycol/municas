<?php

namespace App\Http\Controllers\Seleccion;

use App\Enums\EstadoPostulacion;
use App\Enums\EstadoSustento;
use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Sustento;
use App\Services\AlmacenDeDocumentos;
use App\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

/**
 * Sustento de un expediente para selección (FR-031, FR-035, R-90, Regla 4): redirige a una URL
 * temporal `inline`; el PDF nunca pasa por PHP. Solo los de la versión vigente cuyo archivo
 * sigue en el almacenamiento. `{sustento}` se busca dentro de `{postulacion}` (`scopeBindings`).
 */
class SustentoController extends Controller
{
    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, Postulacion $postulacion, Sustento $sustento, AlmacenDeDocumentos $almacen, Auditor $auditor): RedirectResponse
    {
        Gate::authorize('verExpediente', $postulacion);

        $vigente = $postulacion->estado === EstadoPostulacion::Enviada ? $postulacion->versionVigente : null;

        abort_if(
            $vigente === null
                || $sustento->borrado_en !== null
                || $sustento->estado === EstadoSustento::Rechazado
                || ! $vigente->sustentos()->whereKey($sustento->id)->exists(),
            404,
        );

        // Sin el nombre del archivo: suele llevar el del postulante (FR-035).
        $auditor->registrar('sustento.abierto', $postulacion, ['codigo' => $postulacion->codigo, 'sustento_id' => $sustento->id]);

        return redirect()->away($almacen->urlDeDescarga($sustento->clave, (string) preg_replace('/\.pdf$/i', '', $sustento->nombre)));
    }
}
