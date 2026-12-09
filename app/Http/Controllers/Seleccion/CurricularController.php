<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Actions\Evaluacion\GuardarEvaluacionCurricular;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Enums\TipoBonificacion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\GuardarEvaluacionCurricularRequest;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\MarcaRequisito;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\Reclamo;
use App\Models\Requisito;
use App\Models\User;
use App\Models\VersionPostulacion;
use App\Services\Auditor;
use App\Services\EstadoEfectivo;
use App\Services\ExpedienteEnviado;
use App\Services\PostulacionesDeSeleccion;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Evaluación curricular por postulación (FR-002 a FR-009, FR-039). Ver la lista y el expediente
 * es de RRHH y del comité tras el cierre; marcar es solo del comité vigente, dentro de la
 * ventana. `{postulacion}` se busca dentro de `{convocatoria}` (`scopeBindings`).
 */
class CurricularController extends Controller
{
    private const int POR_PAGINA = 25;

    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, PostulacionesDeSeleccion $seleccion, ResultadosDeEtapa $resultados, RelojDeBaseDeDatos $reloj, GuardaDeEvaluacion $guarda): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $puesto = $request->filled('puesto') ? $convocatoria->puestos()->findOrFail($request->integer('puesto')) : null;
        $estado = EstadoCurricular::tryFrom($request->string('estado')->toString());
        $buscar = trim($request->string('buscar')->toString());
        $requisitosPorPuesto = Requisito::query()->whereIn('puesto_id', $convocatoria->puestos()->select('id'))->useWritePdo()
            ->toBase()->selectRaw('puesto_id, count(*) as total')->groupBy('puesto_id')->pluck('total', 'puesto_id');
        $avance = $resultados->completa($convocatoria, EtapaDeResultados::Curricular);
        $efectivo = EstadoEfectivo::de($convocatoria, $reloj->ahora());
        $reclamos = $guarda->reclamosPendientesDeCorregir($convocatoria, EtapaDeResultados::Curricular);

        return Inertia::render('seleccion/evaluacion/curricular', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo, 'estado_efectivo' => $efectivo->value],
            'puestos' => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Puesto $p): array => ['id' => $p->id, 'cargo' => $p->cargo])->all(),
            'avance' => ['evaluadas' => $avance->evaluadas, 'total' => $avance->total],
            'postulaciones' => $seleccion->enviadas($convocatoria, $puesto)
                ->with(['evaluacion' => fn ($consulta) => $consulta->withCount('marcas')])
                ->when($buscar !== '', fn (Builder $consulta) => $consulta->whereKey($seleccion->coincidencias($convocatoria, $puesto, $buscar)))
                ->when($estado === EstadoCurricular::SinEvaluar, fn (Builder $consulta) => $consulta->where(fn (Builder $donde) => $donde
                    ->whereDoesntHave('evaluacion')
                    ->orWhereHas('evaluacion', fn (Builder $evaluacion) => $evaluacion->where('estado_curricular', EstadoCurricular::SinEvaluar))))
                ->when($estado !== null && $estado !== EstadoCurricular::SinEvaluar, fn (Builder $consulta) => $consulta->whereHas('evaluacion', fn (Builder $evaluacion) => $evaluacion->where('estado_curricular', $estado)))
                ->orderBy('puesto_vigente_id')
                ->orderBy('codigo')
                ->paginate(self::POR_PAGINA)
                ->withQueryString()
                ->through(fn (Postulacion $postulacion): array => $this->fila($postulacion, (int) ($requisitosPorPuesto[$postulacion->puesto_vigente_id] ?? 0), $reclamos[$postulacion->id] ?? null)),
            'filtros' => ['puesto' => $puesto?->id, 'estado' => $estado?->value, 'buscar' => $buscar],
        ]);
    }

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Postulacion $postulacion, ExpedienteEnviado $expediente, GuardaDeEvaluacion $guarda, Auditor $auditor): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $vigente = $postulacion->estado === EstadoPostulacion::Enviada ? $postulacion->versionVigente : null;
        abort_if($vigente === null, 404);

        $auditor->registrar('expediente.abierto', $postulacion, ['codigo' => $postulacion->codigo]);

        $evaluacion = Evaluacion::query()->with('marcas')->where('postulacion_id', $postulacion->id)->useWritePdo()->first();
        $vecinas = $this->vecinas($convocatoria, $postulacion);
        $usuario = $request->user();
        $reclamo = $guarda->reclamoPendienteDeCorregir($postulacion, EtapaDeResultados::Curricular);

        return Inertia::render('seleccion/evaluacion/postulacion', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'postulacion' => ['id' => $postulacion->id, 'codigo' => $postulacion->codigoVisible()],
            'expediente' => $this->conTodosLosRequisitos($expediente->de($vigente), $vigente),
            'evaluacion' => $evaluacion === null ? null : $this->evaluacion($evaluacion),
            'bonificaciones_activas' => array_map(fn (TipoBonificacion $tipo): string => $tipo->value, TipoBonificacion::activasEn($convocatoria)),
            'reclamo_fundado' => $reclamo === null ? null : ['id' => $reclamo->id, 'numero' => $reclamo->numeroVisible()],
            'anterior' => $vecinas['anterior'],
            'siguiente' => $vecinas['siguiente'],
            'puede_evaluar' => $usuario instanceof User
                && Gate::allows('evaluar', [Evaluacion::class, $convocatoria])
                && ($reclamo !== null || $guarda->motivoDeVentanaCerrada($convocatoria, EtapaDeResultados::Curricular) === null),
        ]);
    }

    public function update(GuardarEvaluacionCurricularRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Postulacion $postulacion, GuardarEvaluacionCurricular $guardar): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $guardar->ejecutar($usuario, $convocatoria, $postulacion, $request->version(), $request->marcas(), $request->bonificaciones(), $request->reclamoId());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos la evaluación de la postulación '.$postulacion->codigoVisible().'.']);

        return back();
    }

    /**
     * Todo requisito del puesto aparece y se puede marcar, aunque la versión enviada no traiga su
     * declaración: sin ella se muestra «Sin declaración del postulante» (FR-005). El orden es el
     * del puesto.
     *
     * @param  array<string, mixed>  $expediente
     * @return array<string, mixed>
     */
    private function conTodosLosRequisitos(array $expediente, VersionPostulacion $vigente): array
    {
        $declarados = collect((array) $expediente['requisitos'])->keyBy('id');

        $expediente['requisitos'] = Requisito::query()->where('puesto_id', $vigente->puesto_id)->useWritePdo()
            ->orderBy('orden')->orderBy('id')->get()
            ->map(fn (Requisito $requisito): array => $declarados->get($requisito->id) ?? [
                'id' => $requisito->id,
                'grupo_etiqueta' => $requisito->grupo->etiqueta(),
                'texto' => $requisito->descripcion,
                'declaracion' => 'Sin declaración del postulante',
                'formaciones' => [],
                'experiencias' => [],
                'sustentos' => [],
            ])->values()->all();

        return $expediente;
    }

    /**
     * @return array{id: int, codigo: string, nombres: string, puesto: string, estado_curricular: string, estado_etiqueta: string, marcas_hechas: int, marcas_total: int, reclamo_fundado: array{id: int, numero: string}|null}
     */
    private function fila(Postulacion $postulacion, int $marcasTotal, ?Reclamo $reclamo): array
    {
        $evaluacion = $postulacion->evaluacion;
        $estado = $evaluacion === null ? EstadoCurricular::SinEvaluar : $evaluacion->estado_curricular;

        return [
            'id' => $postulacion->id,
            'codigo' => $postulacion->codigoVisible(),
            'nombres' => $postulacion->datos_suprimidos_en !== null
                ? ExpedienteEnviado::DATOS_ELIMINADOS
                : (string) data_get($postulacion->versionVigente?->contenido, 'identidad.nombres'),
            'puesto' => (string) $postulacion->puestoVigente?->cargo,
            'estado_curricular' => $estado->value,
            'estado_etiqueta' => $estado->etiqueta(),
            'marcas_hechas' => (int) ($evaluacion?->getAttribute('marcas_count') ?? 0),
            'marcas_total' => $marcasTotal,
            'reclamo_fundado' => $reclamo === null ? null : ['id' => $reclamo->id, 'numero' => $reclamo->numeroVisible()],
        ];
    }

    /**
     * @return array{version: int, estado_curricular: string, marcas: array<int, array{cumple: bool, observacion: string|null}>, bonificaciones: array<string, array{aceptada: bool, observacion: string|null}>}
     */
    private function evaluacion(Evaluacion $evaluacion): array
    {
        $bonificaciones = [];

        if ($evaluacion->discapacidad_aceptada !== null) {
            $bonificaciones['discapacidad'] = ['aceptada' => $evaluacion->discapacidad_aceptada, 'observacion' => $evaluacion->discapacidad_observacion];
        }

        if ($evaluacion->ffaa_aceptada !== null) {
            $bonificaciones['ffaa'] = ['aceptada' => $evaluacion->ffaa_aceptada, 'observacion' => $evaluacion->ffaa_observacion];
        }

        return [
            'version' => $evaluacion->version,
            'estado_curricular' => $evaluacion->estado_curricular->value,
            'marcas' => $evaluacion->marcas->mapWithKeys(fn (MarcaRequisito $marca): array => [
                $marca->requisito_id => ['cumple' => $marca->cumple, 'observacion' => $marca->observacion],
            ])->all(),
            'bonificaciones' => $bonificaciones,
        ];
    }

    /**
     * Postulación anterior y siguiente del mismo puesto, por código.
     *
     * @return array{anterior: int|null, siguiente: int|null}
     */
    private function vecinas(Convocatoria $convocatoria, Postulacion $postulacion): array
    {
        $delPuesto = Postulacion::query()->useWritePdo()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada)
            ->where('puesto_vigente_id', $postulacion->puesto_vigente_id);

        return [
            'anterior' => (clone $delPuesto)->where('codigo', '<', $postulacion->codigo)->orderByDesc('codigo')->value('id'),
            'siguiente' => (clone $delPuesto)->where('codigo', '>', $postulacion->codigo)->orderBy('codigo')->value('id'),
        ];
    }
}
