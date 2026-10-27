<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarPlanRequest;
use App\Models\Plan;
use App\Services\Auditor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Planes comerciales (FR-005). Son datos de plataforma: sus auditorías llevan `tenant_id`
 * nulo (FR-018).
 */
class PlanController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Plan::class);

        return Inertia::render('admin/planes/index', [
            'planes' => Plan::query()->withCount('municipalidades')->orderBy('nombre')->get()
                ->map(fn (Plan $plan): array => [...$this->datos($plan), 'municipalidades' => $plan->municipalidades_count])
                ->values(),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Plan::class);

        return Inertia::render('admin/planes/create');
    }

    public function store(GuardarPlanRequest $request, Auditor $auditor): RedirectResponse
    {
        $plan = Plan::query()->create($request->validated());

        $auditor->registrar('plan.creado', $plan, $this->datos($plan));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan creado.']);

        return to_route('admin.planes.index');
    }

    public function edit(Plan $plan): Response
    {
        Gate::authorize('update', $plan);

        return Inertia::render('admin/planes/edit', ['plan' => $this->datos($plan)]);
    }

    public function update(GuardarPlanRequest $request, Plan $plan, Auditor $auditor): RedirectResponse
    {
        $antes = $this->datos($plan);

        $plan->update($request->validated());

        $auditor->registrar('plan.actualizado', $plan, ['antes' => $antes, 'despues' => $this->datos($plan)]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Plan actualizado.']);

        return to_route('admin.planes.index');
    }

    /**
     * @return array{id: int, nombre: string, max_convocatorias_activas: int, max_usuarios: int, max_almacenamiento_mb: int}
     */
    private function datos(Plan $plan): array
    {
        return [
            'id' => $plan->id,
            'nombre' => $plan->nombre,
            'max_convocatorias_activas' => $plan->max_convocatorias_activas,
            'max_usuarios' => $plan->max_usuarios,
            'max_almacenamiento_mb' => $plan->max_almacenamiento_mb,
        ];
    }
}
