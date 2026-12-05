<?php

namespace App\Http\Controllers\Seleccion;

use App\Enums\EstadoPostulacion;
use App\Http\Controllers\Controller;
use App\Models\Convocatoria;
use App\Models\Municipalidad;
use App\Models\Postulacion;
use App\Models\Puesto;
use App\Services\Auditor;
use App\Services\EstadoEfectivo;
use App\Services\ExpedienteEnviado;
use App\Services\PostulacionesDeSeleccion;
use App\Services\RelojDeBaseDeDatos;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lista y expediente en solo lectura (FR-029 a FR-031, FR-033, FR-035, R-90). Antes del cierre
 * RRHH recibe solo el conteo; la lista, el expediente y los nombres exigen `PostulacionPolicy`.
 * `{postulacion}` se busca dentro de `{convocatoria}` (`scopeBindings`): la de otra da 404.
 */
class PostulacionController extends Controller
{
    private const int POR_PAGINA = 25;

    public function index(Request $request, Municipalidad $municipalidad, Convocatoria $convocatoria, PostulacionesDeSeleccion $seleccion, RelojDeBaseDeDatos $reloj): Response
    {
        Gate::authorize('verConteo', [Postulacion::class, $convocatoria]);

        $cerrada = Gate::allows('verLista', [Postulacion::class, $convocatoria]);
        $puesto = $request->filled('puesto')
            ? $convocatoria->puestos()->findOrFail($request->integer('puesto'))
            : null;
        $buscar = trim($request->string('buscar')->toString());
        $efectivo = EstadoEfectivo::de($convocatoria, $reloj->ahora());

        return Inertia::render('seleccion/postulaciones/index', [
            'convocatoria' => [
                'id' => $convocatoria->id,
                'codigo' => $convocatoria->codigo,
                'estado_efectivo' => $efectivo->value,
                'estado_etiqueta' => $efectivo->etiqueta(),
                'postulacion_cierre_en' => $convocatoria->postulacion_cierre_en?->toIso8601String(),
            ],
            'cerrada' => $cerrada,
            'conteo' => $this->conteo($convocatoria),
            'postulaciones' => ! $cerrada ? null : $seleccion->enviadas($convocatoria, $puesto)
                ->when($buscar !== '', fn (Builder $consulta) => $consulta->whereKey($seleccion->coincidencias($convocatoria, $puesto, $buscar)))
                ->orderBy('puesto_vigente_id')
                ->orderBy('ultimo_envio_en')
                ->orderBy('id')
                ->paginate(self::POR_PAGINA)
                ->withQueryString()
                ->through($seleccion->fila(...)),
            'filtros' => ['puesto' => $puesto?->id, 'buscar' => $buscar],
        ]);
    }

    /**
     * Solo la versión vigente de una postulación enviada: una retirada o un borrador dan 404.
     */
    public function show(Municipalidad $municipalidad, Convocatoria $convocatoria, Postulacion $postulacion, ExpedienteEnviado $expediente, Auditor $auditor): Response
    {
        Gate::authorize('verExpediente', $postulacion);

        $vigente = $postulacion->estado === EstadoPostulacion::Enviada ? $postulacion->versionVigente : null;
        abort_if($vigente === null, 404);

        $auditor->registrar('expediente.abierto', $postulacion, ['codigo' => $postulacion->codigo]);

        return Inertia::render('seleccion/postulaciones/show', [
            'convocatoria' => ['id' => $convocatoria->id, 'codigo' => $convocatoria->codigo],
            'postulacion' => ['id' => $postulacion->id, 'codigo' => $postulacion->codigoVisible()],
            'expediente' => $expediente->de($vigente),
        ]);
    }

    /**
     * Enviadas por el puesto de su versión vigente, total y retiradas: sin datos de nadie.
     *
     * @return array{puestos: list<array{id: int, cargo: string, enviadas: int}>, total: int, retiradas: int}
     */
    private function conteo(Convocatoria $convocatoria): array
    {
        $enviadas = fn (): Builder => Postulacion::query()
            ->where('convocatoria_id', $convocatoria->id)
            ->where('estado', EstadoPostulacion::Enviada);

        $puestos = array_values($convocatoria->puestos()->orderBy('orden')->orderBy('id')->get()
            ->map(fn (Puesto $puesto): array => [
                'id' => $puesto->id,
                'cargo' => $puesto->cargo,
                'enviadas' => $enviadas()->where('puesto_vigente_id', $puesto->id)->count(),
            ])->all());

        return [
            'puestos' => $puestos,
            'total' => $enviadas()->count(),
            'retiradas' => $convocatoria->postulaciones()->where('estado', EstadoPostulacion::Retirada)->count(),
        ];
    }
}
