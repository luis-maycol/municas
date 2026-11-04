<?php

namespace App\Http\Controllers\Admin;

use App\Actions\CambiosDePlan\ResolverCambioPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ResolverCambioPlanRequest;
use App\Models\Municipalidad;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\MetricasDeUso;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Solicitudes de cambio de plan para el Súper Admin (FR-027, FR-028): lista filtrada por estado
 * y paginada de 20, y resolución. Cada pendiente trae el precio vigente que se aplicaría y los
 * límites que el uso actual ya supera en el plan solicitado, calculados en lote con
 * `MetricasDeUso`; el formulario de aprobación devuelve ese precio como `precio_esperado_centimos`.
 * Las fechas van en ISO (UTC) y la página las muestra en hora de Lima.
 */
class CambioPlanController extends Controller
{
    /** Filtros de la lista. */
    private const FILTROS = ['pendiente', 'aprobada', 'rechazada', 'retirada'];

    public function index(Request $request, MetricasDeUso $metricasDeUso): Response
    {
        Gate::authorize('viewAny', SolicitudCambioPlan::class);

        $estado = $request->string('estado', 'pendiente')->value();
        $estado = in_array($estado, self::FILTROS, true) ? $estado : 'pendiente';

        $solicitudes = SolicitudCambioPlan::query()
            ->with(['municipalidad', 'planActual', 'planSolicitado'])
            ->where('estado', $estado)
            ->orderByDesc('enviada_en')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $pendientes = $solicitudes->getCollection()->filter(fn (SolicitudCambioPlan $solicitud): bool => $solicitud->estaPendiente());
        $metricas = $metricasDeUso->porMunicipalidades(
            new Collection($pendientes->map(fn (SolicitudCambioPlan $solicitud): Municipalidad => $solicitud->municipalidad)->unique('id')->values()->all()),
        );

        return Inertia::render('admin/cambios-plan/index', [
            'estado' => $estado,
            'solicitudes' => $solicitudes->through(function (SolicitudCambioPlan $solicitud) use ($metricasDeUso, $metricas): array {
                $municipalidad = $solicitud->municipalidad;
                $pendiente = $solicitud->estaPendiente();

                return [
                    'id' => $solicitud->id,
                    'municipalidad' => $municipalidad->razon_social,
                    'plan_actual' => $solicitud->planActual->nombre,
                    'periodo_actual' => $solicitud->periodo_actual->value,
                    'periodo_actual_etiqueta' => $solicitud->periodo_actual->etiqueta(),
                    'precio_actual_centimos' => $solicitud->precio_actual_centimos,
                    'plan_solicitado' => $solicitud->planSolicitado->nombre,
                    'periodo_solicitado' => $solicitud->periodo_solicitado->value,
                    'periodo_solicitado_etiqueta' => $solicitud->periodo_solicitado->etiqueta(),
                    'comentario' => $solicitud->comentario,
                    'enviada_en' => $solicitud->enviada_en->toIso8601String(),
                    'estado' => $solicitud->estado->value,
                    'estado_etiqueta' => $solicitud->estado->etiqueta(),
                    'observacion' => $solicitud->observacion,
                    'resuelta_en' => $solicitud->resuelta_en?->toIso8601String(),
                    'retirada_en' => $solicitud->retirada_en?->toIso8601String(),
                    'precio_aplicado_centimos' => $solicitud->precio_aplicado_centimos,
                    'precio_a_aplicar_centimos' => $pendiente ? $solicitud->planSolicitado->precio($solicitud->periodo_solicitado) : null,
                    'limites_superados' => $pendiente
                        ? $metricasDeUso->limitesSuperados($municipalidad, $solicitud->planSolicitado, $metricas[$municipalidad->id])
                        : [],
                    'municipalidad_activa' => $municipalidad->estaActiva(),
                ];
            }),
        ]);
    }

    public function update(ResolverCambioPlanRequest $request, SolicitudCambioPlan $solicitud, ResolverCambioPlan $resolver): RedirectResponse
    {
        /** @var User $superAdmin */
        $superAdmin = $request->user();

        $resolver->ejecutar($solicitud, $request->aprueba(), $request->observacion(), $request->precioEsperado(), $superAdmin);

        Inertia::flash('toast', $request->aprueba()
            ? ['type' => 'success', 'message' => 'Solicitud aprobada: el nuevo plan ya está vigente.']
            : ['type' => 'success', 'message' => 'Solicitud rechazada.']);

        return back(fallback: route('admin.cambios-plan.index'));
    }
}
