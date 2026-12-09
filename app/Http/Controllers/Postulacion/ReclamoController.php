<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Reclamos\RegistrarReclamo;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Reclamos\PresentarReclamoRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Services\ResultadoDelReclamo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Reclamo del postulante (FR-029, FR-030, FR-041, R-108). La postulación es siempre la del
 * postulante en sesión; la publicación debe ser de esta convocatoria. Aceptado o repetido vuelve a
 * «Mis resultados» con el número del reclamo; fuera de plazo responde 422 en `plazo` con el plazo en
 * hora de Lima; sin derecho a reclamar o con una publicación que ya no es la vigente, 422 en
 * `publicacion_id`. Las rutas del postulante no pasan por el modo solo lectura: una municipalidad
 * suspendida sigue recibiendo reclamos.
 */
class ReclamoController extends Controller
{
    use ConPostulacionDelPostulante;

    /**
     * @throws ValidationException
     */
    public function store(PresentarReclamoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RegistrarReclamo $registrar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        Gate::authorize('presentar', [Reclamo::class, $postulacion]);

        $publicacion = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->useWritePdo()
            ->find($request->publicacionId());

        if ($publicacion === null) {
            throw ValidationException::withMessages(['publicacion_id' => 'Esta publicación no existe en esta convocatoria.']);
        }

        $resultado = $registrar->ejecutar($postulacion, $publicacion, $request->texto());

        if (! $resultado->fueAceptado()) {
            throw ValidationException::withMessages([$resultado->tipo === ResultadoDelReclamo::FUERA_DE_PLAZO ? 'plazo' : 'publicacion_id' => $resultado->mensaje]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $resultado->mensaje]);

        return to_route('postulacion.resultados.show', [$municipalidad, $convocatoria]);
    }
}
