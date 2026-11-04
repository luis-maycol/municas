<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\CambiosDePlan\RetirarCambioPlan;
use App\Actions\CambiosDePlan\SolicitarCambioPlan;
use App\Enums\EstadoSolicitudCambioPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\SolicitarCambioPlanRequest;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\SolicitudCambioPlan;
use App\Models\User;
use App\Services\CatalogoDePlanes;
use App\Services\MetricasDeUso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Mi plan» del RRHH (FR-023 a FR-025, FR-032): plan contratado, uso frente a cada límite,
 * planes visibles con la forma del catálogo público y la solicitud de cambio pendiente o la
 * última resuelta. Única ruta de RRHH donde aparece el nombre de un plan, y solo del propio o
 * de los visibles: un plan oculto que no es el contratado nunca se envía (R-25). El Global
 * Scope resuelve `{solicitud}`: una de otra municipalidad responde 404.
 */
class MiPlanController extends Controller
{
    public function show(Municipalidad $municipalidad, CatalogoDePlanes $catalogo, MetricasDeUso $metricasDeUso): Response
    {
        // Ver «Mi plan» exige lo mismo que solicitar: ser RRHH de la municipalidad.
        Gate::authorize('create', [SolicitudCambioPlan::class, $municipalidad]);

        $plan = $municipalidad->plan;
        $planes = $catalogo->visibles();
        $solicitud = $this->solicitudAMostrar();

        return Inertia::render('rrhh/plan/show', [
            'plan_contratado' => [
                'id' => $plan->id,
                'nombre' => $plan->nombre,
                'periodo' => $municipalidad->periodo->value,
                'periodo_etiqueta' => $municipalidad->periodo->etiqueta(),
                'precio_pactado_centimos' => $municipalidad->precio_pactado_centimos,
                'max_usuarios' => $plan->max_usuarios,
                'max_convocatorias_activas' => $plan->max_convocatorias_activas,
                'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            ],
            'uso' => $metricasDeUso->porMunicipalidad($municipalidad),
            'planes' => $planes,
            'solicitud' => $solicitud === null ? null : $this->resumen($solicitud, $plan, array_column($planes, 'nombre', 'id')),
            'puede_solicitar' => $municipalidad->estaActiva()
                && ($solicitud === null || ! $solicitud->estaPendiente()),
        ]);
    }

    public function store(SolicitarCambioPlanRequest $request, Municipalidad $municipalidad, SolicitarCambioPlan $solicitar): RedirectResponse
    {
        /** @var User $rrhh */
        $rrhh = $request->user();

        $solicitar->ejecutar($rrhh, $request->plan(), $request->periodo(), $request->comentario());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se envió la solicitud de cambio de plan.']);

        return to_route('rrhh.plan.show', $municipalidad);
    }

    public function retirar(Request $request, Municipalidad $municipalidad, SolicitudCambioPlan $solicitud, RetirarCambioPlan $retirar): RedirectResponse
    {
        Gate::authorize('retirar', $solicitud);

        /** @var User $rrhh */
        $rrhh = $request->user();

        $retirar->ejecutar($solicitud, $rrhh);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se retiró la solicitud de cambio de plan.']);

        return to_route('rrhh.plan.show', $municipalidad);
    }

    /**
     * La pendiente o, si no hay, la última aprobada o rechazada. Una retirada no es una
     * resolución: no se muestra.
     */
    private function solicitudAMostrar(): ?SolicitudCambioPlan
    {
        return SolicitudCambioPlan::query()->where('estado', EstadoSolicitudCambioPlan::Pendiente)->first()
            ?? SolicitudCambioPlan::query()
                ->whereIn('estado', [EstadoSolicitudCambioPlan::Aprobada, EstadoSolicitudCambioPlan::Rechazada])
                ->orderByDesc('enviada_en')
                ->orderByDesc('id')
                ->first();
    }

    /**
     * El plan solicitado se nombra solo si es visible o es el contratado; si se ocultó después
     * de enviar la solicitud, va nulo (R-25).
     *
     * @param  array<int, string>  $nombresVisibles
     * @return array{id: int, estado: string, estado_etiqueta: string, plan_solicitado: string|null, periodo_solicitado: string, periodo_solicitado_etiqueta: string, comentario: string, enviada_en: string, observacion: string|null, resuelta_en: string|null, precio_aplicado_centimos: int|null}
     */
    private function resumen(SolicitudCambioPlan $solicitud, Plan $contratado, array $nombresVisibles): array
    {
        $planSolicitado = $solicitud->plan_solicitado_id === $contratado->id
            ? $contratado->nombre
            : ($nombresVisibles[$solicitud->plan_solicitado_id] ?? null);

        return [
            'id' => $solicitud->id,
            'estado' => $solicitud->estado->value,
            'estado_etiqueta' => $solicitud->estado->etiqueta(),
            'plan_solicitado' => $planSolicitado,
            'periodo_solicitado' => $solicitud->periodo_solicitado->value,
            'periodo_solicitado_etiqueta' => $solicitud->periodo_solicitado->etiqueta(),
            'comentario' => $solicitud->comentario,
            'enviada_en' => $solicitud->enviada_en->toIso8601String(),
            'observacion' => $solicitud->observacion,
            'resuelta_en' => $solicitud->resuelta_en?->toIso8601String(),
            'precio_aplicado_centimos' => $solicitud->precio_aplicado_centimos,
        ];
    }
}
