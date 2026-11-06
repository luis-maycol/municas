<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Municipalidad;
use App\Services\MetricasDeUso;
use App\Services\ResumenDePlataforma;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Resumen de la plataforma, inicio del Súper Admin (FR-033 a FR-036, R-29): indicadores
 * agregados, distribución por plan y tabla de municipalidades con los conteos de
 * `MetricasDeUso`. Solo datos de entidades y agregados, nunca de postulantes.
 */
class ResumenController extends Controller
{
    public function __invoke(ResumenDePlataforma $resumen, MetricasDeUso $metricasDeUso): Response
    {
        Gate::authorize('viewAny', Municipalidad::class);

        $municipalidades = Municipalidad::query()
            ->orderBy('razon_social')
            ->orderBy('id')
            ->paginate(20, ['id', 'razon_social', 'slug', 'tipo', 'estado', 'plan_id', 'periodo', 'almacenamiento_usado_bytes']);

        $metricas = $metricasDeUso->porMunicipalidades($municipalidades->getCollection());

        return Inertia::render('admin/inicio', [
            'indicadores' => $resumen->indicadores(),
            'municipalidades' => $municipalidades->through(fn (Municipalidad $municipalidad): array => [
                'id' => $municipalidad->id,
                'razon_social' => $municipalidad->razon_social,
                'slug' => $municipalidad->slug,
                'tipo' => $municipalidad->tipo->value,
                'tipo_etiqueta' => $municipalidad->tipo->etiqueta(),
                'plan' => $metricas[$municipalidad->id]['plan']['nombre'],
                'periodo' => $municipalidad->periodo->value,
                'periodo_etiqueta' => $municipalidad->periodo->etiqueta(),
                'estado' => $municipalidad->estado->value,
                'estado_etiqueta' => $municipalidad->estado->etiqueta(),
                'usuarios' => $metricas[$municipalidad->id]['usuarios'],
                'max_usuarios' => $metricas[$municipalidad->id]['plan']['max_usuarios'],
                'convocatorias_activas' => $metricas[$municipalidad->id]['convocatorias_activas'],
                'max_convocatorias_activas' => $metricas[$municipalidad->id]['plan']['max_convocatorias_activas'],
            ]),
        ]);
    }
}
