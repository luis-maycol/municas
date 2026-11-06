<?php

namespace App\Http\Controllers\Admin;

use App\Actions\Demos\AnonimizarSolicitudDemo;
use App\Actions\Demos\AtenderSolicitudDemo;
use App\Actions\Demos\DescartarSolicitudDemo;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\AtenderDemoRequest;
use App\Models\SolicitudDemo;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Solicitudes de demo de la landing para el Súper Admin (FR-020 a FR-022a): lista filtrada
 * por estado, atención con nota, descarte como spam y anonimización manual. Las fechas se
 * envían en ISO (UTC) y la página las muestra en hora de Lima.
 */
class SolicitudDemoController extends Controller
{
    /** Filtros de la lista; `todas` no filtra. */
    private const FILTROS = ['pendiente', 'atendida', 'descartada', 'todas'];

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SolicitudDemo::class);

        $estado = $request->string('estado', 'pendiente')->value();
        $estado = in_array($estado, self::FILTROS, true) ? $estado : 'pendiente';

        return Inertia::render('admin/demos/index', [
            'estado' => $estado,
            'solicitudes' => SolicitudDemo::query()
                ->with('atendidaPor')
                ->when($estado !== 'todas', fn ($consulta) => $consulta->where('estado', $estado))
                ->orderByDesc('recibida_en')
                ->orderByDesc('id')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (SolicitudDemo $solicitud): array => [
                    'id' => $solicitud->id,
                    'municipalidad_declarada' => $solicitud->municipalidad_declarada,
                    'nombre' => $solicitud->nombre,
                    'cargo' => $solicitud->cargo,
                    'correo' => $solicitud->correo,
                    'celular' => $solicitud->celular,
                    'mensaje' => $solicitud->mensaje,
                    'recibida_en' => $solicitud->recibida_en->toIso8601String(),
                    'estado' => $solicitud->estado->value,
                    'estado_etiqueta' => $solicitud->estado->etiqueta(),
                    'atendida_por' => $solicitud->atendidaPor?->name,
                    'atendida_en' => $solicitud->atendida_en?->toIso8601String(),
                    'nota' => $solicitud->nota,
                    'anonimizada' => $solicitud->estaAnonimizada(),
                    'anonimizada_en' => $solicitud->anonimizada_en?->toIso8601String(),
                ]),
        ]);
    }

    public function update(AtenderDemoRequest $request, SolicitudDemo $solicitud, AtenderSolicitudDemo $atender, DescartarSolicitudDemo $descartar): RedirectResponse
    {
        $superAdmin = $request->user();
        abort_unless($superAdmin instanceof User, 403);

        if ($request->esDescarte()) {
            $descartar->ejecutar($solicitud, $superAdmin);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud descartada como spam; sus datos de contacto se borraron.']);
        } else {
            $atender->ejecutar($solicitud, $request->nota(), $superAdmin);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Solicitud marcada como atendida.']);
        }

        return back(fallback: route('admin.demos.index'));
    }

    public function anonimizar(Request $request, SolicitudDemo $solicitud, AnonimizarSolicitudDemo $anonimizar): RedirectResponse
    {
        Gate::authorize('anonimizar', $solicitud);

        $superAdmin = $request->user();
        abort_unless($superAdmin instanceof User, 403);

        Inertia::flash('toast', $anonimizar->ejecutar($solicitud, $superAdmin)
            ? ['type' => 'success', 'message' => 'Solicitud anonimizada.']
            : ['type' => 'info', 'message' => 'Esta solicitud ya estaba anonimizada.']);

        return back(fallback: route('admin.demos.index'));
    }
}
