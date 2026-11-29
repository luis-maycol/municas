<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Municipalidades\AsignarPlan;
use App\Actions\Municipalidades\RegistrarMunicipalidad;
use App\Enums\EstadoInvitacion;
use App\Enums\PeriodoContratado;
use App\Enums\Rol;
use App\Enums\TipoMunicipalidad;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ActualizarMunicipalidadRequest;
use App\Http\Requests\Admin\RegistrarMunicipalidadRequest;
use App\Models\Invitacion;
use App\Models\Municipalidad;
use App\Models\Plan;
use App\Models\User;
use App\Services\CatalogoDeConvocatorias;
use App\Services\MetricasDeUso;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administración de municipalidades por el Súper Admin (FR-001, FR-002c). Las rutas están en
 * contexto global; el `slug` no se edita aquí sino en `IdentificadorController`.
 */
class MunicipalidadController extends Controller
{
    public function index(): Response
    {
        Gate::authorize('viewAny', Municipalidad::class);

        return Inertia::render('admin/municipalidades/index', [
            'municipalidades' => Municipalidad::query()
                ->with('plan:id,nombre,visible')
                ->orderBy('razon_social')
                ->paginate(20)
                ->through(fn (Municipalidad $municipalidad): array => $this->resumen($municipalidad)),
        ]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Municipalidad::class);

        return Inertia::render('admin/municipalidades/create', $this->opciones());
    }

    public function store(RegistrarMunicipalidadRequest $request, RegistrarMunicipalidad $registrar): RedirectResponse
    {
        $municipalidad = $registrar->ejecutar([
            'razon_social' => $request->string('razon_social')->toString(),
            'ruc' => $request->string('ruc')->toString(),
            'ubigeo' => $request->string('ubigeo')->toString(),
            'tipo' => $request->string('tipo')->toString(),
            'slug' => $request->string('slug')->toString(),
            'plan_id' => $request->integer('plan_id'),
            'periodo' => PeriodoContratado::from($request->string('periodo')->toString()),
            'admin_nombre' => $request->string('admin_nombre')->toString(),
            'admin_email' => $request->string('admin_email')->toString(),
        ], $request->file('logo'));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Municipalidad registrada. Se envió la invitación a su administrador.']);

        return to_route('admin.municipalidades.show', $municipalidad);
    }

    public function show(Municipalidad $municipalidad, MetricasDeUso $metricasDeUso): Response
    {
        Gate::authorize('view', $municipalidad);

        $invitacion = Invitacion::query()
            ->where('tenant_id', $municipalidad->id)
            ->where('rol', Rol::Rrhh)
            ->latest('id')
            ->first();

        return Inertia::render('admin/municipalidades/show', [
            'municipalidad' => $this->resumen($municipalidad->load('plan:id,nombre,visible')),
            'administrador' => $invitacion === null ? null : [
                'nombre' => $invitacion->nombre,
                'email' => $invitacion->email,
                'estado' => $invitacion->estado->value,
                'vence_en' => $invitacion->vence_en->toIso8601String(),
            ],
            'puedeReemitir' => $invitacion !== null && $invitacion->estado !== EstadoInvitacion::Usada,
            // Solo agregados frente al plan; nunca datos de postulantes ni expedientes (FR-016).
            'metricas' => $metricasDeUso->porMunicipalidad($municipalidad),
            // Solo cuentas de RRHH: el Súper Admin puede restablecer su doble factor (FR-014a).
            'cuentasRrhh' => User::query()
                ->where('tenant_id', $municipalidad->id)
                ->where('rol', Rol::Rrhh)
                ->orderBy('name')
                ->get(['id', 'name', 'email', 'desactivado_en', 'two_factor_confirmed_at'])
                ->map(fn (User $usuario): array => [
                    'id' => $usuario->id,
                    'nombre' => $usuario->name,
                    'email' => $usuario->email,
                    'activo' => $usuario->desactivado_en === null,
                    'doble_factor' => $usuario->two_factor_confirmed_at !== null,
                ]),
        ]);
    }

    public function edit(Municipalidad $municipalidad): Response
    {
        Gate::authorize('update', $municipalidad);

        return Inertia::render('admin/municipalidades/edit', [
            'municipalidad' => $this->resumen($municipalidad->load('plan:id,nombre,visible')),
            ...$this->opciones(),
        ]);
    }

    /**
     * Si cambian el plan o el periodo, `AsignarPlan` fija el precio vigente y audita
     * `municipalidad.plan_cambiado` con origen `edicion` (FR-009, R-23). La razón social se ve en
     * el portal: su caché se borra después del commit (FR-034).
     */
    public function update(ActualizarMunicipalidadRequest $request, Municipalidad $municipalidad, AsignarPlan $asignarPlan, CatalogoDeConvocatorias $catalogo): RedirectResponse
    {
        $plan = Plan::query()->findOrFail($request->integer('plan_id'));
        $periodo = PeriodoContratado::from($request->string('periodo')->toString());

        DB::transaction(function () use ($request, $municipalidad, $plan, $periodo, $asignarPlan, $catalogo): void {
            $municipalidad->update($request->safe()->only(['razon_social', 'ruc', 'ubigeo', 'tipo']));
            $catalogo->invalidarMunicipalidad($municipalidad);

            if ($municipalidad->plan_id !== $plan->id || $municipalidad->periodo !== $periodo) {
                $asignarPlan->ejecutar($municipalidad, $plan, $periodo, 'edicion');
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos de la municipalidad actualizados.']);

        return to_route('admin.municipalidades.show', $municipalidad);
    }

    /**
     * @return array<string, mixed>
     */
    private function opciones(): array
    {
        return [
            // Incluye los ocultos: el Súper Admin puede asignarlos (R-23); la página los marca.
            'planes' => Plan::query()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Plan $plan): array => [
                    'id' => $plan->id,
                    'nombre' => $plan->nombre,
                    'visible' => $plan->visible,
                    'precios' => [
                        'mensual' => $plan->precio_mensual_centimos,
                        'trimestral' => $plan->precio_trimestral_centimos,
                        'anual' => $plan->precio_anual_centimos,
                    ],
                ])
                ->values(),
            'periodos' => array_map(
                fn (PeriodoContratado $periodo): array => ['valor' => $periodo->value, 'etiqueta' => $periodo->etiqueta()],
                PeriodoContratado::cases(),
            ),
            'tipos' => array_map(
                fn (TipoMunicipalidad $tipo): array => ['valor' => $tipo->value, 'etiqueta' => $tipo->etiqueta()],
                TipoMunicipalidad::cases(),
            ),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function resumen(Municipalidad $municipalidad): array
    {
        return [
            'id' => $municipalidad->id,
            'razon_social' => $municipalidad->razon_social,
            'ruc' => $municipalidad->ruc,
            'ubigeo' => $municipalidad->ubigeo,
            'tipo' => $municipalidad->tipo->value,
            'slug' => $municipalidad->slug,
            'tipo_etiqueta' => $municipalidad->tipo->etiqueta(),
            'estado' => $municipalidad->estado->value,
            'estado_etiqueta' => $municipalidad->estado->etiqueta(),
            'logo_url' => $municipalidad->logo_ruta === null
                ? null
                : Storage::disk(config()->string('filesystems.default'))->url($municipalidad->logo_ruta),
            'plan_id' => $municipalidad->plan_id,
            'plan' => $municipalidad->relationLoaded('plan') ? $municipalidad->plan->nombre : null,
            'plan_visible' => $municipalidad->relationLoaded('plan') ? $municipalidad->plan->visible : null,
            'periodo' => $municipalidad->periodo->value,
            'periodo_etiqueta' => $municipalidad->periodo->etiqueta(),
            'precio_pactado_centimos' => $municipalidad->precio_pactado_centimos,
        ];
    }
}
