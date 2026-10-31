<?php

namespace App\Http\Controllers\Admin;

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
use App\Services\MetricasDeUso;
use Illuminate\Http\RedirectResponse;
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
                ->with('plan:id,nombre')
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
            // Hasta T160 el periodo no es obligatorio: si falta o no es válido, el alta queda anual.
            'periodo' => PeriodoContratado::tryFrom($request->string('periodo')->toString()) ?? PeriodoContratado::Anual,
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
            'municipalidad' => $this->resumen($municipalidad->load('plan:id,nombre')),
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
            'municipalidad' => $this->resumen($municipalidad),
            ...$this->opciones(),
        ]);
    }

    public function update(ActualizarMunicipalidadRequest $request, Municipalidad $municipalidad): RedirectResponse
    {
        $municipalidad->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Datos de la municipalidad actualizados.']);

        return to_route('admin.municipalidades.show', $municipalidad);
    }

    /**
     * @return array<string, mixed>
     */
    private function opciones(): array
    {
        return [
            'planes' => Plan::query()->orderBy('nombre')->get(['id', 'nombre'])
                ->map(fn (Plan $plan): array => ['id' => $plan->id, 'nombre' => $plan->nombre])
                ->values(),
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
        ];
    }
}
