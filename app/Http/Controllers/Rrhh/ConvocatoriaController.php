<?php

namespace App\Http\Controllers\Rrhh;

use App\Actions\Convocatorias\CrearConvocatoria;
use App\Actions\Convocatorias\EditarConvocatoria;
use App\Actions\Convocatorias\EliminarBorrador;
use App\Enums\GrupoRequisito;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rrhh\GuardarConvocatoriaRequest;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Puesto;
use App\Models\Requisito;
use App\Services\EstadoEfectivo;
use App\Services\RelojDeBaseDeDatos;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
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
    public function index(Municipalidad $municipalidad, RelojDeBaseDeDatos $reloj): Response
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

    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('view', $convocatoria);

        $ahora = $reloj->ahora();
        $convocatoria->load('puestos.requisitos');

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
            'edicion' => EstadoEfectivo::edicionPermitida($convocatoria, $ahora),
            'grupos' => array_map(
                fn (GrupoRequisito $grupo): array => ['valor' => $grupo->value, 'etiqueta' => $grupo->etiqueta()],
                GrupoRequisito::cases(),
            ),
            'hora_servidor' => $ahora->toIso8601String(),
        ]);
    }

    public function update(GuardarConvocatoriaRequest $request, Municipalidad $municipalidad, Convocatoria $convocatoria, EditarConvocatoria $editar): RedirectResponse
    {
        $editar->ejecutar($convocatoria, $request->datos(), $request->version());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Se guardaron los datos de la convocatoria.']);

        return to_route('rrhh.convocatorias.show', [$municipalidad, $convocatoria]);
    }

    public function destroy(Municipalidad $municipalidad, Convocatoria $convocatoria, EliminarBorrador $eliminar): RedirectResponse
    {
        Gate::authorize('delete', $convocatoria);

        $eliminar->ejecutar($convocatoria);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Se eliminó el borrador {$convocatoria->codigo}."]);

        return to_route('rrhh.convocatorias.index', $municipalidad);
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
