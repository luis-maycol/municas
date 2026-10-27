<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Municipalidad;
use App\Services\MetricasDeUso;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Métricas de uso por municipalidad para el Súper Admin (FR-016, SC-006, R-20): datos de la
 * entidad y conteos agregados frente a su plan. Nunca datos de postulantes ni de expedientes.
 */
class MetricasController extends Controller
{
    public function index(MetricasDeUso $metricasDeUso): Response
    {
        Gate::authorize('viewAny', Municipalidad::class);

        $municipalidades = Municipalidad::query()
            ->orderBy('razon_social')
            ->paginate(20, ['id', 'razon_social', 'slug', 'estado', 'plan_id', 'almacenamiento_usado_bytes']);

        $metricas = $metricasDeUso->porMunicipalidades($municipalidades->getCollection());

        return Inertia::render('admin/metricas/index', [
            'municipalidades' => $municipalidades->through(fn (Municipalidad $municipalidad): array => [
                'id' => $municipalidad->id,
                'razon_social' => $municipalidad->razon_social,
                'slug' => $municipalidad->slug,
                'estado' => $municipalidad->estado->value,
                'estado_etiqueta' => $municipalidad->estado->etiqueta(),
                'metricas' => $metricas[$municipalidad->id],
            ]),
        ]);
    }
}
