<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Postulantes\ResolverEliminacionCuenta;
use App\Contracts\PostulacionesAbiertasDelPostulante;
use App\Enums\EstadoSolicitud;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolverSolicitudRequest;
use App\Models\SolicitudEliminacionCuenta;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Revisión de las solicitudes de eliminación de cuenta (FR-019). Aprobar anonimiza la cuenta
 * (R-18). Con la de correcciones, es la única pantalla del Súper Admin con el DNI y los
 * nombres completos de un postulante (FR-016).
 */
class EliminacionCuentaController extends Controller
{
    public function index(PostulacionesAbiertasDelPostulante $postulacionesAbiertas): Response
    {
        return Inertia::render('admin/eliminaciones/index', [
            'solicitudes' => SolicitudEliminacionCuenta::query()
                ->with('postulante')
                ->where('estado', EstadoSolicitud::Pendiente)
                ->orderBy('created_at')
                ->paginate(20)
                ->through(fn (SolicitudEliminacionCuenta $solicitud): array => [
                    'id' => $solicitud->id,
                    'motivo' => $solicitud->motivo,
                    'postulante' => [
                        'dni' => $solicitud->postulante->dni,
                        'nombres' => $solicitud->postulante->nombres,
                    ],
                    'solicitada_en' => $solicitud->created_at?->toIso8601String(),
                    'bloqueo' => $postulacionesAbiertas->existe($solicitud->postulante)
                        ? ResolverEliminacionCuenta::MOTIVO_DE_BLOQUEO
                        : null,
                ]),
        ]);
    }

    public function update(ResolverSolicitudRequest $request, SolicitudEliminacionCuenta $solicitud, ResolverEliminacionCuenta $resolver): RedirectResponse
    {
        $estado = $request->estado();
        $observacion = $request->input('observacion');
        $revisor = $request->user();
        abort_unless($revisor instanceof User, 403);

        $resolver->ejecutar($solicitud, $estado, is_string($observacion) ? $observacion : null, $revisor);

        Inertia::flash('toast', ['type' => 'success', 'message' => $estado === EstadoSolicitud::Aprobada
            ? 'Solicitud aprobada: la cuenta quedó anonimizada y avisamos al postulante.'
            : 'Solicitud rechazada. Avisamos al postulante.']);

        return to_route('admin.eliminaciones.index');
    }
}
