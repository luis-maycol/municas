<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\CancelarConvocatoria;
use App\Actions\Convocatorias\CopiarConvocatoria;
use App\Actions\Convocatorias\CrearConvocatoria;
use App\Actions\Convocatorias\EditarConvocatoria;
use App\Actions\Convocatorias\EliminarBorrador;
use App\Actions\Convocatorias\PublicarConvocatoria;
use App\Enums\CargoComite;
use App\Enums\EstadoConvocatoria;
use App\Enums\GrupoRequisito;
use App\Enums\Rol;
use App\Enums\TipoEtapaEvaluacion;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\CambioDeConvocatoriaRequest;
use App\Http\Requests\Rrhh\CancelarConvocatoriaRequest;
use App\Http\Requests\Rrhh\CopiarConvocatoriaRequest;
use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\ComiteMiembro;
use App\Models\Comunicado;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\EtapaEvaluacion;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\User;
use App\Services\CronogramaDeLima;
use App\Services\EstadoEfectivo;
use App\Services\LimitesDelPlan;
use App\Services\RelojDeBaseDeDatos;
use App\Services\RequisitosParaPublicar;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Convocatorias de la municipalidad actual (FR-001 a FR-006, contracts/rutas-http.md). El
 * Global Scope resuelve `{convocatoria}`: una de otra municipalidad responde 404, nunca 403, y
 * la Policy vuelve a comparar el `tenant_id`. El estado que se muestra es el efectivo, con la
 * hora de la BD (R-64); las decisiones las toman las acciones con la guarda de R-66.
 */
class ConvocatoriaController extends Controller
{
    public function index(Municipalidad $municipalidad, RelojDeBaseDeDatos $reloj, LimitesDelPlan $limites): Response
    {
        Gate::authorize('viewAny', [Convocatoria::class, $municipalidad]);

        $ahora = $reloj->ahora();

        return Inertia::render('rrhh/convocatorias/index', [
            'convocatorias' => Convocatoria::query()
                ->withCount('puestos')
                ->orderByDesc('id')
                ->paginate(20)
                ->through(fn (Convocatoria $convocatoria): array => [
                    'id' => $convocatoria->id,
                    'codigo' => $convocatoria->codigo,
                    ...$this->estado($convocatoria, $ahora),
                    'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
                    'puestos_count' => (int) $convocatoria->getAttribute('puestos_count'),
                ]),
            'limite' => $limites->resumenDeConvocatorias($municipalidad),
        ]);
    }

    public function create(Municipalidad $municipalidad): Response
    {
        Gate::authorize('create', [Convocatoria::class, $municipalidad]);

        return Inertia::render('rrhh/convocatorias/create');
    }

    public function store(GuardarConvocatoriaRequest $request, Municipalidad $municipalidad, CrearConvocatoria $crear): RedirectResponse
    {
        /** @var array{codigo: string, objeto: string} $datos */
        $datos = $request->datos();
        $convocatoria = $crear->ejecutar($datos);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se creó el borrador de la convocatoria. El siguiente paso es agregar sus puestos.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, RelojDeBaseDeDatos $reloj, CronogramaDeLima $cronograma, RequisitosParaPublicar $requisitos): Response
    {
        Gate::authorize('view', $convocatoria);

        $ahora = $reloj->ahora();
        $convocatoria->load(['puestos.requisitos', 'etapasEvaluacion', 'miembrosComite.usuario', 'documentos', 'comunicados']);

        return Inertia::render('rrhh/convocatorias/show', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'objeto' => $convocatoria->objeto,
                'version' => $convocatoria->version,
                ...$this->estado($convocatoria, $ahora),
                'bonificacion_discapacidad' => $convocatoria->bonificacion_discapacidad,
                'bonificacion_ffaa' => $convocatoria->bonificacion_ffaa,
                'publicada_en' => $convocatoria->publicada_en?->toIso8601String(),
                'postulacion_inicio_en' => $convocatoria->postulacion_inicio_en?->toIso8601String(),
                'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
                'afectada_por_suspension' => $convocatoria->afectada_por_suspension,
                'puestos' => $convocatoria->puestos->map(fn (Puesto $puesto): array => [
                    'id' => $puesto->id,
                    'cargo' => $puesto->cargo,
                    'unidad_organica' => $puesto->unidad_organica,
                    'plazas' => $puesto->plazas,
                    'remuneracion_centimos' => $puesto->remuneracion_centimos,
                    'lugar_prestacion' => $puesto->lugar_prestacion,
                    'duracion_contrato' => $puesto->duracion_contrato,
                    'requisitos' => $puesto->requisitos->map(fn (Requisito $requisito): array => [
                        'id' => $requisito->id,
                        'grupo' => $requisito->grupo->value,
                        'descripcion' => $requisito->descripcion,
                    ])->values()->all(),
                ])->values()->all(),
            ],
            'cronograma' => $cronograma->formulario($convocatoria),
            'evaluacion' => collect(TipoEtapaEvaluacion::cases())->mapWithKeys(function (TipoEtapaEvaluacion $tipo) use ($convocatoria): array {
                $etapa = $convocatoria->etapasEvaluacion->first(fn (EtapaEvaluacion $etapa): bool => $etapa->tipo === $tipo);

                return [$tipo->value => $etapa === null ? null : [
                    'peso_porcentaje' => $etapa->peso_porcentaje,
                    'puntaje_maximo' => $etapa->puntaje_maximo,
                    'puntaje_minimo' => $etapa->puntaje_minimo,
                ]];
            })->all(),
            'comite' => $convocatoria->miembrosComite
                ->filter(fn (ComiteMiembro $miembro): bool => $miembro->reemplazado_en === null)
                ->map(fn (ComiteMiembro $miembro): array => [
                    'id' => $miembro->id,
                    'cargo' => $miembro->cargo->value,
                    'cargo_etiqueta' => $miembro->cargo->etiqueta(),
                    'user_id' => $miembro->user_id,
                    'nombre' => $miembro->usuario->name,
                    'desactivado' => $miembro->usuario->desactivado_en !== null,
                    'resolucion_numero' => $miembro->resolucion_numero,
                    'resolucion_fecha' => $miembro->resolucion_fecha->toDateString(),
                ])->values()->all(),
            'personal' => User::query()
                ->whereIn('rol', [Rol::Rrhh, Rol::Evaluador])
                ->whereNull('desactivado_en')
                ->orderBy('name')
                ->get(['id', 'name', 'rol'])
                ->map(fn (User $usuario): array => ['id' => $usuario->id, 'nombre' => $usuario->name, 'rol_etiqueta' => $usuario->rol->etiqueta()])
                ->all(),
            'documentos' => Inertia::always(fn (): array => $this->documentos($convocatoria)),
            'comunicados' => $this->comunicados($convocatoria),
            'faltantes_para_publicar' => $convocatoria->estado === EstadoConvocatoria::Borrador ? $requisitos->faltantesParaPublicar($convocatoria) : [],
            'edicion' => EstadoEfectivo::edicionPermitida($convocatoria, $ahora),
            'prorroga' => $this->prorroga($convocatoria, $ahora),
            'grupos' => array_map(
                fn (GrupoRequisito $grupo): array => ['valor' => $grupo->value, 'etiqueta' => $grupo->etiqueta()],
                GrupoRequisito::cases(),
            ),
            'cargos' => array_map(
                fn (CargoComite $cargo): array => ['valor' => $cargo->value, 'etiqueta' => $cargo->etiqueta()],
                CargoComite::cases(),
            ),
            'documento_max_bytes' => (int) config('municas.documento_max_bytes'),
            'hora_servidor' => $ahora->toIso8601String(),
        ]);
    }

    public function update(GuardarConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, EditarConvocatoria $editar): RedirectResponse
    {
        $editar->ejecutar($convocatoria, $request->datos(), $request->version(), $request->feDeErratas());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardaron los datos de la convocatoria.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function publicar(CambioDeConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, PublicarConvocatoria $publicar): RedirectResponse
    {
        $publicar->ejecutar($convocatoria, $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se publicó la convocatoria {$convocatoria->codigo}."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function cancelar(CancelarConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, CancelarConvocatoria $cancelar): RedirectResponse
    {
        $sustento = $request->sustento();

        if ($sustento === null) {
            throw ValidationException::withMessages(['documento_id' => CancelarConvocatoriaRequest::SIN_SUSTENTO]);
        }

        $cancelar->ejecutar($convocatoria, $request->motivo(), $sustento, $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se canceló la convocatoria {$convocatoria->codigo} y se publicó el comunicado."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    /**
     * Borrador nuevo a partir de esta convocatoria (FR-028); redirige a la copia para completar
     * fechas, comité y documentos.
     */
    public function copiar(CopiarConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, CopiarConvocatoria $copiar): RedirectResponse
    {
        $copia = $copiar->ejecutar($convocatoria, $request->codigo());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se creó el borrador {$copia->codigo} a partir de {$convocatoria->codigo}. Falta completar el cronograma, el comité y los documentos."]);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $copia]);
    }

    public function destroy(Municipalidad $municipalidad, Convocatoria $convocatoria, EliminarBorrador $eliminar): RedirectResponse
    {
        Gate::authorize('delete', $convocatoria);

        $eliminar->ejecutar($convocatoria);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se eliminó el borrador {$convocatoria->codigo}."]);

        return to_route('rrhh.convocatorias.index', $municipalidad);
    }

    /**
     * Documentos de la convocatoria en el orden en que se subieron. La página los recarga con
     * `only: ['documentos']` mientras alguno está en verificación.
     *
     * @return list<array{id: int, tipo: string, tipo_etiqueta: string, nombre: string, estado: string, estado_etiqueta: string, motivo_rechazo: string|null, tamano_bytes: int|null, vigente: bool}>
     */
    private function documentos(Convocatoria $convocatoria): array
    {
        return array_values(DocumentoConvocatoria::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->orderBy('id')
            ->get()
            ->map(fn (DocumentoConvocatoria $documento): array => [
                'id' => $documento->id,
                'tipo' => $documento->tipo->value,
                'tipo_etiqueta' => $documento->tipo->etiqueta(),
                'nombre' => $documento->nombre,
                'estado' => $documento->estado->value,
                'estado_etiqueta' => $documento->estado->etiqueta(),
                'motivo_rechazo' => $documento->motivo_rechazo,
                'tamano_bytes' => $documento->tamano_bytes,
                'vigente' => $documento->estaVigente(),
            ])
            ->all());
    }

    /**
     * Comunicados en orden de publicación, como se ven en el portal (FR-025).
     *
     * @return list<array{id: int, tipo: string, tipo_etiqueta: string, titulo: string, texto: string, publicado_en: string, documento: array{id: int, nombre: string}|null}>
     */
    private function comunicados(Convocatoria $convocatoria): array
    {
        $documentos = $convocatoria->documentos->keyBy('id');

        return array_values($convocatoria->comunicados->map(function (Comunicado $comunicado) use ($documentos): array {
            $documento = $comunicado->documento_id === null ? null : $documentos->get($comunicado->documento_id);

            return [
                'id' => $comunicado->id,
                'tipo' => $comunicado->tipo->value,
                'tipo_etiqueta' => $comunicado->tipo->etiqueta(),
                'titulo' => $comunicado->titulo,
                'texto' => $comunicado->texto,
                'publicado_en' => $comunicado->publicado_en->toIso8601String(),
                'documento' => $documento === null ? null : ['id' => $documento->id, 'nombre' => $documento->nombre],
            ];
        })->all());
    }

    /**
     * Qué ofrece la pestaña «Prórroga» (FR-023, FR-024), con el estado efectivo: la prórroga en
     * postulación y la reapertura tras una suspensión, antes de la evaluación curricular. Solo
     * orienta la interfaz: `RegistrarProrroga` lo vuelve a decidir en la BD.
     *
     * @return array{disponible: bool, reapertura: bool}
     */
    private function prorroga(Convocatoria $convocatoria, CarbonImmutable $ahora): array
    {
        $efectivo = EstadoEfectivo::de($convocatoria, $ahora);

        return [
            'disponible' => $efectivo === EstadoConvocatoria::EnPostulacion,
            'reapertura' => $efectivo === EstadoConvocatoria::Cerrada
                && $convocatoria->afectada_por_suspension
                && $convocatoria->curricular_inicio_en?->greaterThan($ahora) === true,
        ];
    }

    /**
     * @return array{estado: string, estado_efectivo: string, estado_etiqueta: string}
     */
    private function estado(Convocatoria $convocatoria, CarbonImmutable $ahora): array
    {
        $efectivo = EstadoEfectivo::de($convocatoria, $ahora);

        return [
            'estado' => $convocatoria->estado->value,
            'estado_efectivo' => $efectivo->value,
            'estado_etiqueta' => $efectivo->etiqueta(),
        ];
    }
}
