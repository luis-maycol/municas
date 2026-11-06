<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Planes\EliminarPlan;
use App\Actions\Planes\GuardarPlan;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarPlanRequest;
use App\Models\Plan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Planes comerciales con precios en céntimos e IGV incluido (FR-001 a FR-005, FR-008). Son
 * datos de plataforma: sus auditorías llevan `tenant_id` nulo (FR-018 de la 001). Crear y
 * editar pasa por `GuardarPlan`; eliminar, por `EliminarPlan`.
 */
class PlanController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Plan::class);

        return Inertia::render('admin/planes/index', [
            'planes' => Plan::query()->withCount('municipalidades')->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Plan $plan): array => [...$this->datos($plan), 'municipalidades' => $plan->municipalidades_count])
                ->values(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Plan::class);

        return Inertia::render('admin/planes/create');
    }

    public function store(GuardarPlanRequest $request, GuardarPlan $guardarPlan): RedirectResponse
    {
        $guardarPlan->ejecutar($request->datos());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan creado.']);

        return to_route('admin.planes.index');
    }

    public function edit(Plan $plan): Response
    {
        Gate::authorize('update', $plan);

        return Inertia::render('admin/planes/edit', ['plan' => $this->datos($plan)]);
    }

    public function update(GuardarPlanRequest $request, Plan $plan, GuardarPlan $guardarPlan): RedirectResponse
    {
        $guardarPlan->ejecutar($request->datos(), $plan, $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan actualizado.']);

        return to_route('admin.planes.index');
    }

    public function destroy(Plan $plan, EliminarPlan $eliminarPlan): RedirectResponse
    {
        Gate::authorize('delete', $plan);

        $eliminarPlan->ejecutar($plan);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan eliminado.']);

        return to_route('admin.planes.index');
    }

    /**
     * Precios en céntimos: la página los muestra con `formatearSoles` y «incluye IGV».
     *
     * @return array{id: int, nombre: string, descripcion: string, max_convocatorias_activas: int, max_usuarios: int, max_almacenamiento_mb: int, precio_mensual_centimos: int, precio_trimestral_centimos: int, precio_anual_centimos: int, visible: bool, recomendado: bool, orden: int, version: int}
     */
    private function datos(Plan $plan): array
    {
        return [
            'id' => $plan->id,
            'nombre' => $plan->nombre,
            'descripcion' => $plan->descripcion,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
            'precio_mensual_centimos' => $plan->precio_mensual_centimos,
            'precio_trimestral_centimos' => $plan->precio_trimestral_centimos,
            'precio_anual_centimos' => $plan->precio_anual_centimos,
            'visible' => $plan->visible,
            'recomendado' => $plan->recomendado,
            'orden' => $plan->orden,
            'version' => $plan->version,
        ];
    }
}
