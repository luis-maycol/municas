<?php

namespace App\Http\Controllers\Seleccion;

use App\Actions\Evaluacion\GuardaDeEvaluacion;
use App\Actions\Evaluacion\GuardarEntrevista;
use App\Enums\CriterioEntrevista;
use App\Enums\EstadoCurricular;
use App\Enums\EstadoEntrevista;
use App\Enums\EstadoPostulacion;
use App\Enums\EtapaDeResultados;
use App\Http\Controllers\Controller;
use App\Http\Requests\Evaluacion\GuardarEntrevistaRequest;
use App\Models\Convocatoria;
use App\Models\Evaluacion;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Models\Reclamo;
use App\Models\User;
use App\Services\CalculadoraDeResultados;
use App\Services\EstadoEfectivo;
use App\Services\ExpedienteEnviado;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadosDeEtapa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Entrevista de los aptos (FR-010 a FR-013, FR-033). Ver la lista es de RRHH y del comité tras el
 * cierre; registrar es solo del comité vigente. Los puntajes viajan en centésimas enteras y la
 * pantalla los formatea. `{postulacion}` se busca dentro de `{convocatoria}` (`scopeBindings`).
 */
class EntrevistaController extends Controller
{
    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, ResultadosDeEtapa $resultados, CalculadoraDeResultados $calculadora, GuardaDeEvaluacion $guarda, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('verAvance', [Evaluacion::class, $convocatoria]);

        $limites = $resultados->limitesDeEntrevista($convocatoria);
        $avance = $resultados->completa($convocatoria, EtapaDeResultados::Entrevista);
        $ventana = $guarda->motivoDeVentanaCerrada($convocatoria, EtapaDeResultados::Entrevista);
        $curricular = $guarda->motivoDeEntrevistaBloqueada($convocatoria);
        $bloqueo = $ventana ?? $curricular;
        $reclamos = $guarda->reclamosPendientesDeCorregir($convocatoria, EtapaDeResultados::Entrevista);
        $aptas = Postulacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada)
            ->whereHas('evaluacion', fn ($consulta) => $consulta->where('estado_curricular', EstadoCurricular::Apta))
            ->with(['versionVigente', 'evaluacion'])
            ->orderBy('codigo')
            ->get()
            ->groupBy('puesto_vigente_id');

        return Inertia::render('seleccion/evaluacion/entrevista', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo, 'estado_efectivo' => EstadoEfectivo::de($convocatoria, $reloj->ahora())->value],
            'maximo' => $limites['maximo'],
            'minimo' => $limites['minimo'],
            'maximos' => $calculadora->maximosDeCriterio($limites['maximo']),
            'avance' => ['registradas' => $avance->evaluadas, 'total' => $avance->total],
            'puestos' => $convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()
                ->map(fn (Puesto $puesto): array => [
                    'id' => $puesto->id,
                    'cargo' => $puesto->cargo,
                    'aptos' => $aptas->get($puesto->id, collect())->map(fn (Postulacion $postulacion): array => $this->apto($postulacion, $reclamos[$postulacion->id] ?? null))->values()->all(),
                ])->all(),
            'bloqueo' => $bloqueo,
            'puede_evaluar' => $bloqueo === null && Gate::allows('evaluar', [Evaluacion::class, $convocatoria]),
            // Con la ventana cerrada, solo quien tiene un reclamo fundado puede corregirse (R-109).
            'corregible_por_reclamo' => $ventana !== null && $curricular === null && Gate::allows('evaluar', [Evaluacion::class, $convocatoria]),
        ]);
    }

    public function update(GuardarEntrevistaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, Postulacion $postulacion, GuardarEntrevista $guardar): RedirectResponse
    {
        $usuario = $request->user();
        abort_unless($usuario instanceof User, 403);

        $guardar->ejecutar($usuario, $convocatoria, $postulacion, $request->version(), $request->puntajes(), $request->noSePresento(), $request->reclamoId());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos la entrevista de la postulación '.$postulacion->codigoVisible().'.']);

        return back();
    }

    /**
     * @return array{id: int, codigo: string, nombres: string, version: int, estado_entrevista: string, estado_etiqueta: string, criterios: array<string, int|null>, suma: int|null, reclamo_fundado: array{id: int, numero: string}|null}
     */
    private function apto(Postulacion $postulacion, ?Reclamo $reclamo): array
    {
        $evaluacion = $postulacion->evaluacion;
        abort_if($evaluacion === null, 404);

        $criterios = [
            CriterioEntrevista::Experiencia->value => $evaluacion->entrevista_experiencia,
            CriterioEntrevista::ConocimientoDelPuesto->value => $evaluacion->entrevista_conocimiento,
            CriterioEntrevista::CulturaGeneral->value => $evaluacion->entrevista_cultura,
            CriterioEntrevista::Razonamiento->value => $evaluacion->entrevista_razonamiento,
        ];

        $conPuntajes = $evaluacion->estado_entrevista !== EstadoEntrevista::Pendiente && $evaluacion->estado_entrevista !== EstadoEntrevista::NoSePresento;

        return [
            'id' => $postulacion->id,
            'codigo' => $postulacion->codigoVisible(),
            'nombres' => $postulacion->datos_suprimidos_en !== null
                ? ExpedienteEnviado::DATOS_ELIMINADOS
                : (string) data_get($postulacion->versionVigente?->contenido, 'identidad.nombres'),
            'version' => $evaluacion->version,
            'estado_entrevista' => $evaluacion->estado_entrevista->value,
            'estado_etiqueta' => $evaluacion->estado_entrevista->etiqueta(),
            'criterios' => $criterios,
            'suma' => $conPuntajes ? array_sum($criterios) : null,
            'reclamo_fundado' => $reclamo === null ? null : ['id' => $reclamo->id, 'numero' => $reclamo->numeroVisible()],
        ];
    }
}
