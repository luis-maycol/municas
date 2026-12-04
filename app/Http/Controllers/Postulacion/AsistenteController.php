<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\GuardarBorrador;
use App\Actions\Postulaciones\IniciarPostulacion;
use App\Enums\EstadoPostulacion;
use App\Enums\EstadoSustento;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\CambiarPuestoRequest;
use App\Http\Requests\Postulacion\GuardarBonificacionesRequest;
use App\Http\Requests\Postulacion\GuardarRespuestaRequest;
use App\Http\Requests\Postulacion\IniciarPostulacionRequest;
use App\Http\Requests\Postulacion\MarcarDeclaracionesRequest;
use App\Models\Convocatoria;
use App\Models\DocumentoConvocatoria;
use App\Models\ExperienciaLaboral;
use App\Models\FormacionAcademica;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Models\Sustento;
use App\Services\DeclaracionRequerida;
use App\Services\EstadoEfectivo;
use App\Services\ExpedienteEnviado;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
use App\Services\TextoLegalRellenado;
use App\Services\TextosLegalesVigentes;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Asistente de la postulación (FR-001, FR-004, FR-005, FR-038, R-82, R-97): Puesto → Datos →
 * Declaraciones → Expediente → Revisión → Confirmación. `store` inicia la postulación eligiendo
 * el puesto (R-83). `show` lee del Primary (`leer.primary`); el estado efectivo y el motivo por el
 * que no se puede postular solo sirven para mostrar (R-64): el plazo lo decide el envío.
 */
class AsistenteController extends Controller
{
    use ConPostulacionDelPostulante;

    /** @var list<string> */
    private const array PASOS = ['puesto', 'datos', 'declaraciones', 'expediente', 'revision', 'confirmacion'];

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RelojDeBaseDeDatos $reloj, TextosLegalesVigentes $textos, ExpedienteEnviado $expediente): Response
    {
        $this->exigirPublicada($convocatoria);

        $postulante = $this->postulante($request);
        $postulacion = Postulacion::delPostulanteEn($postulante, $convocatoria)?->load('versionVigente');
        $ahora = $reloj->ahora();
        $motivo = ResultadoDelEnvio::porDisponibilidad($convocatoria, $municipalidad, $ahora);
        $efectivo = EstadoEfectivo::de($convocatoria, $ahora);

        return Inertia::render('postulacion/asistente', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'municipalidad' => [
                    'slug' => $municipalidad->slug,
                    'razon_social' => $municipalidad->razon_social,
                    'estado' => $municipalidad->estado->value,
                ],
                'estado_efectivo' => $efectivo->value,
                'estado_etiqueta' => $efectivo->etiqueta(),
                'postulacion_inicio_en' => $this->iso($convocatoria->postulacion_inicio_en),
                'postulacion_cierre_en' => $this->iso($convocatoria->postulacion_cierre_en),
                'bonificaciones' => [
                    'discapacidad' => $convocatoria->bonificacion_discapacidad,
                    'ffaa' => $convocatoria->bonificacion_ffaa,
                ],
                'formatos' => $convocatoria->formatosVigentes()->get()
                    ->map(fn (DocumentoConvocatoria $formato): array => ['id' => $formato->id, 'nombre' => $formato->nombre, 'sha256' => $formato->sha256])
                    ->values()->all(),
            ],
            'disponibilidad' => ['puede_postular' => $motivo === null, 'motivo' => $motivo?->mensaje],
            'puestos' => $this->puestos($convocatoria),
            'postulacion' => $postulacion === null ? null : $this->postulacion($postulacion),
            'perfil' => $this->perfil($postulante),
            'sustentos' => $postulacion === null ? [] : $this->sustentos($postulacion),
            // La versión vigente en solo lectura: es lo que se muestra tras el cierre (FR-027).
            'expediente' => $postulacion?->versionVigente === null ? null : $expediente->de($postulacion->versionVigente),
            'textos_legales' => array_map(fn (TextoLegalRellenado $texto): array => [
                'id' => $texto->id,
                'tipo' => DeclaracionRequerida::tipoDe($texto->clave)->value,
                'clave' => $texto->clave->value,
                'version' => $texto->version,
                'titulo' => $texto->titulo,
                'contenido' => $texto->contenido,
                'sha256' => $texto->sha256,
            ], $textos->vigentes($municipalidad)),
            'limites' => $this->limites($postulacion),
            'paso' => $this->paso($request->string('paso')->toString(), $postulacion),
            'aviso_cierre_minutos' => (int) config('municas.aviso_cierre_minutos'),
            'hora_servidor' => $ahora->utc()->format('Y-m-d\TH:i:s.v\Z'),
        ]);
    }

    public function store(IniciarPostulacionRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, IniciarPostulacion $iniciar): RedirectResponse
    {
        $this->exigirPublicada($convocatoria);

        $puesto = $request->puesto();
        abort_unless($puesto instanceof Puesto, 422);

        $postulacion = $iniciar->ejecutar($convocatoria, $puesto, $this->postulante($request));

        $paso = match ($postulacion->estado) {
            EstadoPostulacion::Borrador => 'datos',
            EstadoPostulacion::Enviada => 'confirmacion',
            EstadoPostulacion::Retirada => 'revision',
        };

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => $paso]);
    }

    /**
     * Cambio de puesto como corrección (FR-008a): la ficha se rehace según los requisitos del
     * puesto nuevo y la versión nueva se crea al reenviar.
     */
    public function puesto(CambiarPuestoRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarBorrador $guardar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);

        $puesto = $request->puesto();
        abort_unless($puesto instanceof Puesto, 422);

        $cambiada = $guardar->puesto($postulacion, $puesto, $request->integer('revision'));

        if ($cambiada->puesto_id !== $postulacion->puesto_id) {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Cambiamos tu puesto. Rehaz tu ficha con los requisitos del puesto nuevo.']);
        }

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'datos']);
    }

    /**
     * Respuesta a un requisito del puesto del borrador (FR-011, FR-012). `{requisito}` llega como
     * texto y se busca entre los requisitos de ese puesto: uno de otro puesto responde 404.
     */
    public function respuesta(GuardarRespuestaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, string $requisito, GuardarBorrador $guardar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);
        $delPuesto = $postulacion->puesto->requisitos()->whereKey((int) $requisito)->first();

        abort_if($delPuesto === null, 404);

        $guardar->respuesta(
            $postulacion,
            $delPuesto,
            $request->integer('revision'),
            trim($request->string('declaracion')->toString()),
            $request->entradas('formaciones'),
            $request->entradas('experiencias'),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos tu respuesta.']);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'expediente']);
    }

    /**
     * Bonificaciones de ley marcadas (FR-018): solo las activas en la convocatoria.
     */
    public function bonificaciones(GuardarBonificacionesRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarBorrador $guardar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);

        $guardar->bonificaciones($postulacion, $request->integer('revision'), $request->bonificaciones());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos tus bonificaciones.']);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'expediente']);
    }

    /**
     * Declaraciones, formatos y consentimiento marcados (FR-019, FR-020, R-89): solo el borrador;
     * la aceptación se registra al enviar.
     */
    public function declaraciones(MarcarDeclaracionesRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, GuardarBorrador $guardar): RedirectResponse
    {
        $postulacion = $this->postulacionDe($request, $convocatoria);

        $guardar->declaraciones($postulacion, $request->integer('revision'), $request->declaraciones());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Guardamos tus declaraciones.']);

        return to_route('postulacion.show', [$municipalidad, $convocatoria, 'paso' => 'expediente']);
    }

    /**
     * Puestos con sus requisitos en el orden de los grupos y del puesto.
     *
     * @return list<array<string, mixed>>
     */
    private function puestos(Convocatoria $convocatoria): array
    {
        return array_values($convocatoria->puestos()->with('requisitos')->orderBy('orden')->orderBy('id')->get()
            ->map(fn (Puesto $puesto): array => [
                'id' => $puesto->id,
                'cargo' => $puesto->cargo,
                'unidad_organica' => $puesto->unidad_organica,
                'plazas' => $puesto->plazas,
                'remuneracion_centimos' => $puesto->remuneracion_centimos,
                'requisitos' => array_values($puesto->requisitos
                    ->sortBy(fn (Requisito $requisito): array => [array_search($requisito->grupo, $requisito->grupo::cases(), true), $requisito->orden, $requisito->id])
                    ->map(fn (Requisito $requisito): array => [
                        'id' => $requisito->id,
                        'grupo' => $requisito->grupo->value,
                        'grupo_etiqueta' => $requisito->grupo->etiqueta(),
                        'descripcion' => $requisito->descripcion,
                    ])->all()),
            ])->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function postulacion(Postulacion $postulacion): array
    {
        $vigente = $postulacion->versionVigente;

        return [
            'codigo' => $postulacion->codigoVisible(),
            'estado' => $postulacion->estado->value,
            'puesto_id' => $postulacion->puesto_id,
            'borrador' => $postulacion->borrador,
            'revision' => $postulacion->revision,
            'cambios_sin_enviar' => $postulacion->tieneCambiosSinEnviar(),
            'version_vigente' => $vigente === null ? null : [
                'numero' => $vigente->numero,
                'enviada_en' => $vigente->enviada_en->utc()->format('Y-m-d\TH:i:s.u\Z'),
                'huella' => $vigente->huella_expediente,
                'sello' => $vigente->sello,
                'constancia_lista' => $vigente->constancia_clave !== null,
            ],
        ];
    }

    /**
     * Identidad de solo lectura (FR-036), que se corrige desde el perfil, y las entradas del perfil
     * que se pueden elegir para cada requisito (FR-011, FR-013).
     *
     * @return array<string, mixed>
     */
    private function perfil(Postulante $postulante): array
    {
        return [
            'dni' => $postulante->dni,
            'nombres' => $postulante->nombres,
            'fecha_nacimiento' => $postulante->fecha_nacimiento->format('Y-m-d'),
            'formaciones' => $postulante->formaciones()->orderByDesc('fecha_obtencion')->orderBy('id')->get()
                ->map(fn (FormacionAcademica $formacion): array => [
                    'id' => $formacion->id,
                    'descripcion' => "{$formacion->nivel->etiqueta()} en {$formacion->carrera} · {$formacion->institucion}",
                ])->values()->all(),
            'experiencias' => $postulante->experiencias()->orderByDesc('fecha_inicio')->orderBy('id')->get()
                ->map(fn (ExperienciaLaboral $experiencia): array => [
                    'id' => $experiencia->id,
                    'descripcion' => "{$experiencia->cargo} · {$experiencia->entidad}",
                ])->values()->all(),
        ];
    }

    /**
     * Sustentos del borrador con su estado (FR-015).
     *
     * @return list<array<string, mixed>>
     */
    private function sustentos(Postulacion $postulacion): array
    {
        return array_values($postulacion->sustentosVinculados()->get()
            ->map(fn (Sustento $sustento): array => [
                'id' => $sustento->id,
                'requisito_id' => $sustento->requisito_id,
                'bonificacion' => $sustento->bonificacion?->value,
                'nombre' => $sustento->nombre,
                'tamano' => $sustento->tamano_bytes ?? $sustento->tamano_declarado_bytes,
                'estado' => $sustento->estado->value,
                'estado_etiqueta' => $sustento->estado->etiqueta(),
                'paginas' => $sustento->paginas,
                'motivo' => $sustento->motivo_rechazo,
            ])->all());
    }

    /**
     * Límites del expediente y lo usado, sin contar los rechazados (FR-016, R-87).
     *
     * @return array{archivo_bytes: int, expediente_bytes: int, archivos: int, usado_bytes: int, usados: int}
     */
    private function limites(?Postulacion $postulacion): array
    {
        $usados = $postulacion?->sustentosVinculados()->where('estado', '<>', EstadoSustento::Rechazado);

        return [
            'archivo_bytes' => (int) config('municas.sustento_max_bytes'),
            'expediente_bytes' => (int) config('municas.expediente_max_bytes'),
            'archivos' => (int) config('municas.expediente_max_archivos'),
            'usado_bytes' => $usados === null ? 0 : (int) (clone $usados)->sum('tamano_declarado_bytes'),
            'usados' => $usados === null ? 0 : (clone $usados)->count(),
        ];
    }

    /**
     * El paso pedido si está habilitado; si no, el que corresponde al estado de la postulación.
     */
    private function paso(string $pedido, ?Postulacion $postulacion): string
    {
        if ($postulacion === null) {
            return 'puesto';
        }

        $enviada = $postulacion->version_vigente_id !== null;

        if (in_array($pedido, self::PASOS, true) && ($pedido !== 'confirmacion' || $enviada)) {
            return $pedido;
        }

        return $postulacion->estado === EstadoPostulacion::Enviada && ! $postulacion->tieneCambiosSinEnviar() ? 'confirmacion' : 'datos';
    }

    private function iso(?CarbonImmutable $instante): ?string
    {
        return $instante?->utc()->format('Y-m-d\TH:i:s.v\Z');
    }
}
