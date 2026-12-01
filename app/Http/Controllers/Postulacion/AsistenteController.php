<?php

namespace App\Http\Controllers\Postulacion;

use App\Actions\Postulaciones\GuardarBorrador;
use App\Actions\Postulaciones\IniciarPostulacion;
use App\Enums\EstadoPostulacion;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Postulacion\Concerns\ConPostulacionDelPostulante;
use App\Http\Requests\Postulacion\GuardarRespuestaRequest;
use App\Http\Requests\Postulacion\IniciarPostulacionRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Postulante;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use App\Services\ResultadoDelEnvio;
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

    public function show(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, RelojDeBaseDeDatos $reloj): Response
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
            ],
            'disponibilidad' => ['puede_postular' => $motivo === null, 'motivo' => $motivo?->mensaje],
            'puestos' => $this->puestos($convocatoria),
            'postulacion' => $postulacion === null ? null : $this->postulacion($postulacion),
            'perfil' => $this->perfil($postulante),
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
     * Identidad de solo lectura (FR-036); se corrige desde el perfil.
     *
     * @return array{dni: string|null, nombres: string|null, fecha_nacimiento: string}
     */
    private function perfil(Postulante $postulante): array
    {
        return [
            'dni' => $postulante->dni,
            'nombres' => $postulante->nombres,
            'fecha_nacimiento' => $postulante->fecha_nacimiento->format('Y-m-d'),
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
