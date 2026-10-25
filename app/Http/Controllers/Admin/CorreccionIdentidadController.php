<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Postulantes\PedirValidacionCorreccion;
use App\Actions\Postulantes\ResolverCorreccionIdentidad;
use App\Enums\EstadoSolicitud;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PedirValidacionRequest;
use App\Http\Requests\Admin\ResolverSolicitudRequest;
use App\Models\SolicitudCorreccionIdentidad;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Revisión de las solicitudes de corrección de identidad (FR-010a). Con la de eliminaciones,
 * es la única pantalla del Súper Admin con el DNI y los nombres completos de un postulante,
 * y solo los de las solicitudes pendientes (FR-016, R-20).
 */
class CorreccionIdentidadController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('admin/correcciones/index', [
            'solicitudes' => SolicitudCorreccionIdentidad::query()
                ->with('postulante')
                ->where('estado', EstadoSolicitud::Pendiente)
                ->orderBy('revision_vence_en')
                ->paginate(20)
                ->through(fn (SolicitudCorreccionIdentidad $solicitud): array => [
                    'id' => $solicitud->id,
                    'campo' => $solicitud->campo,
                    'campo_etiqueta' => $solicitud->etiquetaDelCampo(),
                    'valor_actual' => $solicitud->valor_actual,
                    'valor_solicitado' => $solicitud->valor_solicitado,
                    'motivo' => $solicitud->motivo,
                    'postulante' => [
                        'dni' => $solicitud->postulante->dni,
                        'nombres' => $solicitud->postulante->nombres,
                    ],
                    'solicitada_en' => $solicitud->created_at?->toIso8601String(),
                    'revision_vence_en' => $solicitud->revision_vence_en->toIso8601String(),
                ]),
        ]);
    }

    public function update(ResolverSolicitudRequest $request, SolicitudCorreccionIdentidad $solicitud, ResolverCorreccionIdentidad $resolver): RedirectResponse
    {
        $estado = $request->estado();
        $observacion = $request->input('observacion');

        $resolver->ejecutar($solicitud, $estado, is_string($observacion) ? $observacion : null, self::revisor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => $estado === EstadoSolicitud::Aprobada
            ? 'Corrección aprobada. Avisamos al postulante.'
            : 'Corrección rechazada. Avisamos al postulante.']);

        return to_route('admin.correcciones.index');
    }

    public function validacion(PedirValidacionRequest $request, SolicitudCorreccionIdentidad $solicitud, PedirValidacionCorreccion $pedir): RedirectResponse
    {
        $pedir->ejecutar($solicitud, $request->string('consulta')->toString(), self::revisor($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Enviamos tu consulta al correo del postulante.']);

        return to_route('admin.correcciones.index');
    }

    private static function revisor(Request $request): User
    {
        $revisor = $request->user();

        abort_unless($revisor instanceof User, 403);

        return $revisor;
    }
}
