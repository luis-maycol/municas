<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Reclamos\ResolverReclamo;
use App\Enums\EstadoReclamo;
use App\Enums\EtapaDeResultados;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reclamos\ResolverReclamoRequest;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Publicacion;
use App\Models\Reclamo;
use App\Models\ResultadoPublicado;
use App\Models\User;
use App\Services\ExpedienteEnviado;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Reclamos de la convocatoria (FR-031, FR-033): los ve RRHH y el comité tras el cierre, agrupados
 * por etapa y publicación; los resuelve solo el comité vigente. Los nombres salen de la fila
 * congelada de la publicación (vacía tras la retención) y el texto libre viaja como dato para
 * mostrarse siempre como texto plano. `{reclamo}` se busca dentro de `{convocatoria}`
 * (`scopeBindings`).
 */
class ReclamoController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $publicaciones = Publicacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->orderBy('etapa')
            ->orderBy('numero')
            ->useWritePdo()
            ->get();
        $reclamos = Reclamo::query()
            ->with('postulacion')
            ->where('convocatoria_id', $convocatoria->id)
            ->orderBy('presentado_en')
            ->orderBy('id')
            ->useWritePdo()
            ->get()
            ->groupBy('publicacion_id');
        $nombres = ResultadoPublicado::query()
            ->whereIn('publicacion_id', $publicaciones->modelKeys())
            ->whereIn('postulacion_id', $reclamos->flatten()->pluck('postulacion_id')->unique()->all())
            ->useWritePdo()
            ->get()
            ->mapWithKeys(fn (ResultadoPublicado $fila): array => [$fila->publicacion_id.'-'.$fila->postulacion_id => $fila->nombres]);

        $usuario = $request->user();
        $puedeResolver = $usuario instanceof User && Gate::allows('evaluar', [Evaluacion::class, $convocatoria]);

        return Inertia::render('seleccion/reclamos/index', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'etapas' => collect(EtapaDeResultados::cases())
                ->map(fn (EtapaDeResultados $etapa): array => [
                    'etapa' => $etapa->value,
                    'etiqueta' => $etapa->etiqueta(),
                    'publicaciones' => $publicaciones->where('etapa', $etapa)->values()->map(fn (Publicacion $publicacion): array => [
                        'id' => $publicacion->id,
                        'numero' => $publicacion->numero,
                        'publicada_en' => $publicacion->publicada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                        'reclamos' => ($reclamos->get($publicacion->id) ?? collect())->map(fn (Reclamo $reclamo): array => [
                            'id' => $reclamo->id,
                            'numero' => $reclamo->numeroVisible(),
                            'postulacion_id' => $reclamo->postulacion_id,
                            'codigo' => $reclamo->postulacion->codigoVisible(),
                            'nombres' => $reclamo->postulacion->datos_suprimidos_en !== null
                                ? ExpedienteEnviado::DATOS_ELIMINADOS
                                : (string) ($nombres->get($publicacion->id.'-'.$reclamo->postulacion_id) ?? '—'),
                            'texto' => $reclamo->texto,
                            'presentado_en' => $reclamo->presentado_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                            'estado' => $reclamo->estado->value,
                            'estado_etiqueta' => $reclamo->estado->etiqueta(),
                            'respuesta' => $reclamo->respuesta,
                        ])->values()->all(),
                    ])->all(),
                ])
                ->filter(fn (array $etapa): bool => $etapa['publicaciones'] !== [])
                ->values()
                ->all(),
            'pendientes' => $reclamos->flatten()->where('estado', EstadoReclamo::Presentado)->count(),
            'puede_resolver' => $puedeResolver,
        ]);
    }

    public function update(ResolverReclamoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Reclamo $reclamo, ResolverReclamo $resolver): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $resuelto = $resolver->ejecutar($reclamo, $request->estado(), $request->respuesta(), $usuario);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Resolvimos el {$resuelto->numeroVisible()} como {$resuelto->estado->value}."]);

        return back();
    }
}
