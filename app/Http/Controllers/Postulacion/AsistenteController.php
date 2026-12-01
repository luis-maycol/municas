<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\IniciarPostulacion;
use App\Enums\EstadoPostulacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\IniciarPostulacionRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asistente de la postulación (FR-001, FR-005, FR-038, R-82, R-97): Puesto → Datos →
 * Declaraciones → Expediente → Revisión → Confirmación. `store` inicia la postulación eligiendo
 * el puesto (R-83).
 */
class AsistenteController extends Controller
{
    use ConPostulacionDelPostulante;

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria): Response
    {
        $this->exigirPublicada($convocatoria);

        $postulacion = Postulacion::delPostulanteEn($this->postulante($request), $convocatoria);

        return Inertia::render('postulacion/asistente', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'postulacion' => $postulacion === null ? null : [
                'codigo' => $postulacion->codigoVisible(),
                'estado' => $postulacion->estado->value,
                'puesto_id' => $postulacion->puesto_id,
                'revision' => $postulacion->revision,
            ],
        ]);
    }

    public function store(IniciarPostulacionRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, IniciarPostulacion $iniciar): RedirectResponse
    {
        $this->exigirPublicada($convocatoria);

        $puesto = $request->puesto();
        abort_unless($puesto instanceof Puesto, 422);

        $postulacion = $iniciar->ejecutar($convocatoria, $puesto, $this->postulante($request));

        $paso = match ($postulacion->estado) {
            EstadoPostulacion::Borrador => 'datos',
            EstadoPostulacion::Enviada => 'confirmacion',
            EstadoPostulacion::Retirada => 'revision',
        };

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => $paso]);
    }
}
