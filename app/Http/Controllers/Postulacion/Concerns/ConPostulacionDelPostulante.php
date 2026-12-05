<?php

namespace App\Http\Controllers\Postulacion\Concerns;

use App\Enums\EstadoConvocatoria;
use App\Models\Convocatoria;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * La postulación de las rutas `postulacion.*` es siempre la del postulante en sesión para la
 * convocatoria de la ruta (R-82): nunca se busca por un ID, así que la de otro postulante no se
 * puede nombrar. Un borrador de convocatoria no existe para el postulante (404).
 */
trait ConPostulacionDelPostulante
{
    private function postulante(Request $request): Postulante
    {
        $usuario = $request->user();
        $postulante = $usuario instanceof User ? $usuario->postulante : null;

        abort_unless($postulante instanceof Postulante, 403);

        return $postulante;
    }

    private function exigirPublicada(Convocatoria $convocatoria): void
    {
        abort_if($convocatoria->estado === EstadoConvocatoria::Borrador, 404);
    }

    /**
     * La postulación del postulante en sesión, o 404 si no tiene.
     */
    private function postulacionDe(Request $request, Convocatoria $convocatoria): Postulacion
    {
        $this->exigirPublicada($convocatoria);

        return Postulacion::delPostulanteEn($this->postulante($request), $convocatoria) ?? abort(404);
    }
}
