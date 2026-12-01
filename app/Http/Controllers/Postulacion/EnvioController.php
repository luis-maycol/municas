<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\ConfirmarPostulacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\EnviarPostulacionRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * Envío de la postulación (FR-002 a FR-008, FR-019 a FR-021, R-84, R-89). Aceptado o repetido:
 * confirmación con el código, el número, la hora, la huella y el sello. Fuera de plazo,
 * municipalidad inactiva o convocatoria no disponible: 422 en `plazo`; borrador cambiado u otra
 * versión: 422 en `revision`; declaraciones sin aceptar o cambiadas: 422 en `aceptaciones`.
 */
class EnvioController extends Controller
{
    use ConPostulacionDelPostulante;

    public function store(EnviarPostulacionRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ConfirmarPostulacion $confirmar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);

        $resultado = $confirmar->ejecutar($postulacion, $request->integer('revision'), $request->aceptaciones(), (string) $request->ip());

        if (! $resultado->exitoso()) {
            throw ValidationException::withMessages([$resultado->campo() => $resultado->mensaje]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $resultado->mensaje]);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'confirmacion']);
    }
}
